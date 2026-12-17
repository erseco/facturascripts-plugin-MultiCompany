#!/usr/bin/env bash
#
# This file is part of MultiCompany plugin for FacturaScripts.
# Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
#
# Checks around a release, so that it never builds from another commit,
# never overwrites what is already published, and says what was published.
#
#   bin/release-check.sh preflight TAG
#       The checkout is the tagged commit, which is on origin/main, carries
#       TAG as its facturascripts.ini version and passed CI, and no release of
#       TAG already exists with other metadata or with a ZIP. When GitHub
#       cannot say whether the release exists (authentication, permissions,
#       network), it stops: it never assumes there is none.
#   bin/release-check.sh verify TAG ZIP
#       The published release has the expected prerelease flag, is not a
#       draft, and its ZIP is byte for byte the one built here.
#   bin/release-check.sh forja VERSION STATUS BUILD_VERSION
#       The forja stored the expected version and status.
#
# It only reads: GitHub is queried with `gh` (a fake one in the tests).

set -euo pipefail

fail() {
    echo "Release check failed: $*" >&2
    exit 1
}

expected_prerelease() {
    "$(dirname "$0")/release-status.sh" "$1" | sed -n 's/^prerelease=//p'
}

preflight() {
    local tag="$1" version head tagged
    version="${tag#v}"
    head="$(git rev-parse HEAD)"
    tagged="$(git rev-list -n 1 "refs/tags/$tag" 2>/dev/null)" || fail "tag $tag does not exist"
    [[ "$head" == "$tagged" ]] || fail "the checkout ($head) is not the tagged commit ($tagged)"
    git merge-base --is-ancestor "$tagged" origin/main || fail "$tag ($tagged) is not on origin/main"

    # the version is written in the commit, never corrected while releasing
    local declared
    declared="$(sed -n 's/^version *= *//p' facturascripts.ini | tr -d "'\" \r")"
    [[ "$declared" == "$version" ]] || fail "facturascripts.ini says version '$declared', the tag is $version"

    local ci
    ci="$(gh run list --workflow ci.yml --commit "$tagged" --event push --json conclusion,status 2>&1)" \
        || fail "cannot read the CI runs of $tagged: $ci"
    jq -e 'any(.[]; .status == "completed" and .conclusion == "success")' <<< "$ci" > /dev/null \
        || fail "no successful CI run on main for $tagged yet"

    local release error
    error="$(mktemp)"
    if ! release="$(gh release view "$tag" --json isDraft,isPrerelease,assets 2> "$error")"; then
        if grep -qi 'release not found' "$error"; then
            rm -f "$error"
            echo "No release of $tag yet: it will be created from $tagged"
            return
        fi
        fail "cannot tell whether release $tag exists: $(tr '\n' ' ' < "$error")"
    fi
    rm -f "$error"
    # a release already exists: a rerun after a partial publication may only
    # add the missing ZIP to a release that has exactly the expected metadata
    local expected
    expected="$(expected_prerelease "$version")"
    [[ "$(jq -r .isDraft <<< "$release")" == "false" ]] || fail "release $tag exists as a draft"
    [[ "$(jq -r .isPrerelease <<< "$release")" == "$expected" ]] \
        || fail "release $tag exists with prerelease=$(jq -r .isPrerelease <<< "$release"), expected $expected"
    if jq -e --arg name "MultiCompany-$version.zip" 'any(.assets[]; .name == $name)' <<< "$release" > /dev/null; then
        fail "release $tag already has MultiCompany-$version.zip; published artifacts are never replaced"
    fi
    echo "Release $tag exists with the expected metadata and no ZIP: the ZIP will be added"
}

verify() {
    local tag="$1" zip="$2" version release expected tmp
    version="${tag#v}"
    expected="$(expected_prerelease "$version")"
    release="$(gh release view "$tag" --json isDraft,isPrerelease,assets)" || fail "release $tag not found after publishing"
    [[ "$(jq -r .isDraft <<< "$release")" == "false" ]] || fail "release $tag is a draft"
    [[ "$(jq -r .isPrerelease <<< "$release")" == "$expected" ]] || fail "release $tag prerelease flag is not $expected"
    tmp="$(mktemp -d)"
    trap 'rm -rf "$tmp"' RETURN
    gh release download "$tag" --pattern "$(basename "$zip")" --dir "$tmp" || fail "$(basename "$zip") is not attached to $tag"
    cmp -s "$zip" "$tmp/$(basename "$zip")" || fail "the published ZIP differs from the built one"
    echo "Release $tag verified: prerelease=$expected, $(basename "$zip") matches the build"
}

forja() {
    local version="$1" status="$2" stored_version="$3" stored_status="${4:-}"
    [[ "$stored_version" == "$version" ]] || fail "the forja stored version '$stored_version', expected $version"
    [[ "$stored_status" == "$status" ]] || fail "the forja build status is '$stored_status', expected $status"
    echo "Forja build verified: version $version, status $status"
}

command="${1:-}"
shift || true
case "$command" in
    preflight) [[ $# -eq 1 ]] || fail "usage: preflight TAG"; preflight "$@" ;;
    verify) [[ $# -eq 2 ]] || fail "usage: verify TAG ZIP"; verify "$@" ;;
    forja) [[ $# -ge 3 ]] || fail "usage: forja VERSION STATUS BUILD_VERSION [BUILD_STATUS]"; forja "$@" ;;
    *) fail "usage: bin/release-check.sh preflight|verify|forja ..." ;;
esac
