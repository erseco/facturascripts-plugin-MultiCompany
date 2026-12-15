#!/usr/bin/env bash
#
# This file is part of MultiCompany plugin for FacturaScripts.
# Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
#
# Prints the GitHub prerelease flag and the forja status for a version.
# FacturaScripts only accepts integer or one-decimal numeric versions.
#
# Usage: bin/release-status.sh 0.2
# Output:
#   prerelease=true
#   forja_status=beta

set -euo pipefail

version="${1:-}"
version="${version#v}"

if [[ ! "$version" =~ ^[0-9]+(\.[0-9])?$ ]]; then
    echo "Invalid version: '${version}'. FacturaScripts accepts 1 or 1.2" >&2
    exit 1
fi

major="${version%%.*}"
if (( major == 0 )); then
    echo "prerelease=true"
    echo "forja_status=beta"
else
    echo "prerelease=false"
    echo "forja_status=stable"
fi
