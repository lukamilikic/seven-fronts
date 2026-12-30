#!/bin/sh
# Tests the resolver, then builds the native binary and the WASI module into build/.
# Needs Blood 0.0.22, clang 16+ and wasm-ld on PATH. Run on Linux or in WSL.
set -eu
cd "$(dirname "$0")"
blood check
blood lint
blood test
mkdir -p build
blood build resolver.main --release -o build/resolver
blood build resolver.main --release --target wasm32-wasi -o build/resolver.wasm
(cd build && sha256sum resolver > resolver.sha256)
ls -l build
