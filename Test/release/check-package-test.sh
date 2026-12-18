#!/usr/bin/env bash
# Check the actual ZIP first, then change one file per case.
set -euo pipefail

version="$1"
archive="dist/MultiCompany-$version.zip"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
mkdir -p "$work/MultiCompany/Controller"
sh bin/check-package.sh "$archive" "$version"

reject_file() {
    local file="MultiCompany/$1"
    cat > "$work/$file"
    cp "$archive" "$work/bad.zip"
    (cd "$work" && zip -q bad.zip "$file")
    if sh bin/check-package.sh "$work/bad.zip" "$version"; then
        echo "Package check accepted invalid $file" >&2
        exit 1
    fi
}

reject_file README.md < docs/demo.md
reject_file Controller/DemoLogin.php < /dev/null
reject_file multicompany.json <<< '{'
reject_file multicompany.json <<< '{"version":1,"controllers":{"Missing":"company"}}'
wrong="${version/./x}"
[[ "$wrong" != "$version" ]] || wrong="x$version"
reject_file facturascripts.ini <<< "version = $wrong"
