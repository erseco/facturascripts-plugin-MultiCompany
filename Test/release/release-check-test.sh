#!/usr/bin/env bash
#
# Tests bin/release-check.sh without publishing anything: a throwaway git
# repository stands in for the checkout and a fake gh for GitHub.
# Usage: Test/release/release-check-test.sh

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
failures=0

# the fake gh answers from $FAKE_RELEASE (JSON; unset: not found), $FAKE_GH_ERROR
# (any other failure of release view), $FAKE_CI (JSON runs), $FAKE_CI_ERROR and
# $FAKE_ASSET (file path)
mkdir -p "$WORK/bin"
cat > "$WORK/bin/gh" << 'EOF'
#!/usr/bin/env bash
case "$1 $2" in
    "release view")
        if [[ -n "${FAKE_GH_ERROR:-}" ]]; then echo "$FAKE_GH_ERROR" >&2; exit 1; fi
        if [[ -z "${FAKE_RELEASE:-}" ]]; then echo "release not found" >&2; exit 1; fi
        echo "$FAKE_RELEASE" ;;
    "run list")
        [[ " $* " == *" --branch main "* && " $* " == *" --event push "* && " $* " == *" --limit 1 "* ]] || exit 2
        [[ " $* " == *" --commit $(git rev-parse HEAD) "* ]] || exit 2
        if [[ -n "${FAKE_CI_ERROR:-}" ]]; then echo "$FAKE_CI_ERROR" >&2; exit 1; fi
        if [[ -n "${FAKE_CI:-}" ]]; then echo "$FAKE_CI"; else echo '[{"status":"completed","conclusion":"success"}]'; fi ;;
    "release download")
        [[ -n "${FAKE_ASSET:-}" ]] || exit 1
        version="${3#v}"
        while [[ $# -gt 0 ]]; do [[ "$1" == "--dir" ]] && dir="$2"; shift; done
        cp "$FAKE_ASSET" "$dir/MultiCompany-$version.zip" ;;
    *) exit 2 ;;
esac
EOF
chmod +x "$WORK/bin/gh"
export PATH="$WORK/bin:$PATH"

# a repository with main, a tag on main, a tag off main and a tag on main whose
# facturascripts.ini still says the previous version
git init -q -b main "$WORK/repo"
cd "$WORK/repo"
printf "name = 'MultiCompany'\nversion = 0.6\nmin_version = 2026.7\n" > facturascripts.ini
git add facturascripts.ini
git -c user.name=t -c user.email=t@example.invalid commit -q -m one
git tag 0.6
git -c user.name=t -c user.email=t@example.invalid commit -q --allow-empty -m two
git tag 0.8
git update-ref refs/remotes/origin/main HEAD
git switch -q -c side
git -c user.name=t -c user.email=t@example.invalid commit -q --allow-empty -m side
git tag 0.7
git switch -q main

check() {
    local expect="$1" name="$2"
    shift 2
    if output="$("$ROOT/bin/release-check.sh" "$@" 2>&1)"; then result=pass; else result=fail; fi
    if [[ "$result" == "$expect" ]]; then
        echo "ok - $name"
    else
        echo "not ok - $name (expected $expect): $output"
        failures=$((failures + 1))
    fi
}

echo zip > "$WORK/MultiCompany-0.6.zip"
echo other > "$WORK/other.zip"

git checkout -q 0.6
unset FAKE_RELEASE FAKE_ASSET
check pass "preflight: tagged commit on main, no release yet" preflight 0.6
git checkout -q main
check fail "preflight: checkout is not the tagged commit" preflight 0.6
git checkout -q 0.7
check fail "preflight: tag is not on main" preflight 0.7
git checkout -q 0.6
check fail "preflight: unknown tag" preflight 9.9
git checkout -q 0.8
check fail "preflight: facturascripts.ini has another version" preflight 0.8
git checkout -q 0.6

export FAKE_CI='[]'
check fail "preflight: no CI run for the commit" preflight 0.6
export FAKE_CI='[{"status":"completed","conclusion":"failure"}]'
check fail "preflight: CI failed" preflight 0.6
export FAKE_CI='[{"status":"in_progress","conclusion":""}]'
check fail "preflight: CI still running" preflight 0.6
unset FAKE_CI
export FAKE_CI_ERROR='HTTP 403: Resource not accessible by integration'
check fail "preflight: CI runs cannot be read" preflight 0.6
unset FAKE_CI_ERROR

export FAKE_GH_ERROR='HTTP 401: Bad credentials'
check fail "preflight: authentication failure is not a missing release" preflight 0.6
export FAKE_GH_ERROR='HTTP 403: Resource not accessible by integration'
check fail "preflight: permission failure is not a missing release" preflight 0.6
export FAKE_GH_ERROR='error connecting to api.github.com'
check fail "preflight: network failure is not a missing release" preflight 0.6
export FAKE_GH_ERROR='HTTP 502: Bad Gateway'
check fail "preflight: API failure is not a missing release" preflight 0.6
unset FAKE_GH_ERROR

export FAKE_RELEASE='{"isDraft":false,"isPrerelease":true,"assets":[]}'
check pass "preflight: partial release with expected metadata and no ZIP" preflight 0.6
export FAKE_RELEASE='{"isDraft":false,"isPrerelease":false,"assets":[]}'
check fail "preflight: existing 0.x release that is not a prerelease" preflight 0.6
export FAKE_RELEASE='{"isDraft":true,"isPrerelease":true,"assets":[]}'
check fail "preflight: existing draft" preflight 0.6
export FAKE_RELEASE='{"isDraft":false,"isPrerelease":true,"assets":[{"name":"MultiCompany-0.6.zip"}]}'
check fail "preflight: ZIP already published" preflight 0.6

export FAKE_ASSET="$WORK/MultiCompany-0.6.zip"
check pass "verify: prerelease with the built ZIP" verify 0.6 "$WORK/MultiCompany-0.6.zip"
export FAKE_ASSET="$WORK/other.zip"
check fail "verify: published ZIP differs" verify 0.6 "$WORK/MultiCompany-0.6.zip"
unset FAKE_ASSET
check fail "verify: ZIP missing" verify 0.6 "$WORK/MultiCompany-0.6.zip"
export FAKE_RELEASE='{"isDraft":false,"isPrerelease":false,"assets":[]}'
export FAKE_ASSET="$WORK/MultiCompany-0.6.zip"
check fail "verify: 0.x published as a stable release" verify 0.6 "$WORK/MultiCompany-0.6.zip"
unset FAKE_RELEASE
check fail "verify: release missing" verify 0.6 "$WORK/MultiCompany-0.6.zip"

echo stable > "$WORK/MultiCompany-1.0.zip"
export FAKE_ASSET="$WORK/MultiCompany-1.0.zip"
export FAKE_RELEASE='{"isDraft":false,"isPrerelease":false,"assets":[]}'
check pass "verify: stable release with the built ZIP" verify v1.0 "$FAKE_ASSET"
export FAKE_RELEASE='{"isDraft":false,"isPrerelease":true,"assets":[]}'
check fail "verify: stable version published as a prerelease" verify 1.0 "$FAKE_ASSET"

cat > CHANGELOG.md <<'EOF'
## [1.1] - pendiente
Otra versión
## [1.0] - pendiente
### Cambios
Catálogos por empresa
## [0.6]
Nota anterior
EOF
check pass "notes: select the exact version" notes v1.0 "$FAKE_ASSET"
if [[ "$output" != *"Catálogos por empresa"* || "$output" == *"Otra versión"* || "$output" == *"Nota anterior"* \
    || "$output" != *"$(shasum -a 256 "$FAKE_ASSET" | cut -d ' ' -f1)"* ]]; then
    echo "not ok - incorrect release notes or checksum"
    failures=$((failures + 1))
fi
check fail "notes: mismatched ZIP" notes 1.2 "$FAKE_ASSET"
echo missing > "$WORK/MultiCompany-1.2.zip"
check fail "notes: missing version" notes 1.2 "$WORK/MultiCompany-1.2.zip"
check fail "notes: missing asset" notes 1.0 missing.zip

check pass "forja: beta build of 0.6" forja 0.6 beta 0.6 beta
check pass "forja: stable build of 1.0" forja 1.0 stable 1.0 stable
check pass "forja: version displayed as an integer" forja 1.0 stable 1 stable
check fail "forja: different stable version" forja 1.0 stable 1.1 stable
check fail "forja: incomplete stable publication" forja 1.0 stable 1.0 beta
check fail "forja: build left as stable" forja 0.6 beta 0.6 stable
check fail "forja: no status reported" forja 0.6 beta 0.6
check fail "forja: other version stored" forja 0.6 beta 0.5 beta

if [[ $failures -gt 0 ]]; then
    echo "$failures release check test(s) failed"
    exit 1
fi
echo "All release check tests passed"
