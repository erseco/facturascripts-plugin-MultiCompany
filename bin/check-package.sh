#!/bin/sh
# Checks a built package: usage bin/check-package.sh dist/MultiCompany-X.zip X
set -eu

ZIP="$1"
VERSION="$2"
DIR="$(cd "$(dirname "$0")" && pwd)"
LIST="$(mktemp)"
trap 'rm -f "$LIST"' EXIT
unzip -Z1 "$ZIP" > "$LIST"

fail() {
    echo "Package check failed: $1" >&2
    exit 1
}

for file in facturascripts.ini Init.php multicompany.json; do
    grep -qx "MultiCompany/$file" "$LIST" || fail "missing $file"
done

# nothing listed in the exclusion manifest may be packaged
grep -v '^#' "$DIR/package-exclude.txt" | sed -n 's|^\./||p' | while read -r path; do
    if grep -q "^MultiCompany/$path\(/\|$\)" "$LIST"; then
        fail "excluded path packaged: $path"
    fi
done

unzip -p "$ZIP" MultiCompany/facturascripts.ini | grep -qE "^version[[:space:]]*=[[:space:]]*$VERSION$" \
    || fail "facturascripts.ini is not version $VERSION"

# Documentation in older packages included the demo logins.
if unzip -p "$ZIP" | LC_ALL=C grep -aqE 'Demo1234!|admin/admin|mc_demo_'; then
    fail "demo credentials in production files"
fi

# Every public controller must be available after installation.
unzip -p "$ZIP" MultiCompany/multicompany.json | php -r '
    $data = json_decode(stream_get_contents(STDIN), true);
    if (!is_array($data)) { fwrite(STDERR, "invalid multicompany.json\n"); exit(1); }
    $names = array_merge(array_keys($data["controllers"] ?? []), array_keys($data["actions"] ?? []));
    echo implode("\n", array_unique($names)), "\n";
' | while read -r controller; do
    [ -z "$controller" ] && continue
    grep -qx "MultiCompany/Controller/$controller.php" "$LIST" \
        || fail "multicompany.json declares $controller, which is not packaged"
done

echo "Package OK: $ZIP"
