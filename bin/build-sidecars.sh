#!/usr/bin/env bash

set -euo pipefail

root_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
source_dir="${root_dir}/resources/sidecar"

for architecture in amd64 arm64; do
    output="${root_dir}/bin/mongo-sidecar-linux-${architecture}"
    (
        cd "${source_dir}"
        CGO_ENABLED=0 GOOS=linux GOARCH="${architecture}" go build -trimpath -ldflags="-s -w" -o "${output}" .
    )
done

(
    cd "${root_dir}/bin"
    shasum -a 256 mongo-sidecar-linux-amd64 mongo-sidecar-linux-arm64 > checksums.sha256
)
