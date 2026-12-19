#!/usr/bin/env bash
# The trusted runner supplies the owner documents and their digests (§24).
set -euo pipefail
status=$(git status --porcelain) || exit 2
if [[ -n "$status" ]]; then
    echo "Security evidence requires a clean checkout." >&2
    exit 2
fi
cmp devkit.lock .kcode/composer.lock || exit 2
mkdir -p build/security
# Include workflows and tests, which git archive omits via export-ignore.
source_digest=$(git ls-tree -r -z HEAD | sha256sum | cut -d' ' -f1)
exec kcode --no-docker security:scan \
    --config="${KCODE_SECURITY_CONFIG:-}" --config-sha256="${KCODE_SECURITY_CONFIG_SHA256:-}" \
    --policy="${KCODE_SECURITY_POLICY:-}" --policy-sha256="${KCODE_SECURITY_POLICY_SHA256:-}" \
    --revision="$(git rev-parse HEAD)" --source-sha256="$source_digest" --state=clean \
    --json=build/security/security-evidence.json --sarif=build/security/security.sarif
