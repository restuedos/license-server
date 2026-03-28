#!/usr/bin/env bash
set -euo pipefail

# Run from license-server repo root: ./scripts/generate-keys.sh
REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SERVER_KEYS_DIR="${REPO_ROOT}/storage/keys"
CLIENT_KEYS_DIR="${REPO_ROOT}/client-keys"

mkdir -p "${SERVER_KEYS_DIR}" "${CLIENT_KEYS_DIR}"

openssl genpkey -algorithm RSA -out "${SERVER_KEYS_DIR}/license-decrypt-private.rsa" -pkeyopt rsa_keygen_bits:2048
openssl rsa -pubout -in "${SERVER_KEYS_DIR}/license-decrypt-private.rsa" -out "${CLIENT_KEYS_DIR}/license-encryption-public.rsa"

openssl genpkey -algorithm RSA -out "${SERVER_KEYS_DIR}/license-sign-private.rsa" -pkeyopt rsa_keygen_bits:2048
openssl rsa -pubout -in "${SERVER_KEYS_DIR}/license-sign-private.rsa" -out "${CLIENT_KEYS_DIR}/license-verification-public.rsa"

chmod 600 "${SERVER_KEYS_DIR}/license-decrypt-private.rsa" "${SERVER_KEYS_DIR}/license-sign-private.rsa"
chmod 644 "${CLIENT_KEYS_DIR}/license-encryption-public.rsa" "${CLIENT_KEYS_DIR}/license-verification-public.rsa"

echo "Done."
echo "- Server private keys (never commit): ${SERVER_KEYS_DIR}"
echo "- Client public keys (copy into app; directory is gitignored): ${CLIENT_KEYS_DIR}"
