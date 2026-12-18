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

for file in facturascripts.ini Init.php multicompany.json Table/multicompany_user_company.xml Table/multicompany_catalog.xml; do
    grep -Fqx "MultiCompany/$file" "$LIST" || fail "missing $file"
done

# nothing listed in the exclusion manifest may be packaged
grep -v '^#' "$DIR/package-exclude.txt" | sed -n 's|^\./||p' | while read -r path; do
    if grep -q "^MultiCompany/$path\(/\|$\)" "$LIST"; then
        fail "excluded path packaged: $path"
    fi
done

unzip -p "$ZIP" MultiCompany/facturascripts.ini | sed -n 's/^version[[:space:]]*=[[:space:]]*//p' | grep -Fqx "$VERSION" \
    || fail "facturascripts.ini is not version $VERSION"

# Documentation in older packages included the demo logins.
if unzip -p "$ZIP" | LC_ALL=C grep -aqE 'Demo1234!|admin/admin|mc_demo_'; then
    fail "demo credentials in production files"
fi

# Every public controller must be available after installation.
unzip -p "$ZIP" MultiCompany/multicompany.json | php -r '
    require $argv[1] . "/../Lib/PluginDeclarations.php";
    $json = stream_get_contents(STDIN);
    if (\FacturaScripts\Plugins\MultiCompany\Lib\PluginDeclarations::problemsInJson($json)) {
        fwrite(STDERR, "invalid multicompany.json\n");
        exit(1);
    }
    $data = json_decode($json, true);
    $paths = file($argv[2], FILE_IGNORE_NEW_LINES);
    foreach (array_keys(($data["controllers"] ?? []) + ($data["actions"] ?? [])) as $controller) {
        if (!in_array("MultiCompany/Controller/$controller.php", $paths, true)) {
            fwrite(STDERR, "missing controller: $controller\n");
            exit(1);
        }
    }
' "$DIR" "$LIST"

echo "Package OK: $ZIP"
