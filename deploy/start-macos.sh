#!/bin/bash
# Pełny start lokalnego sklepu na macOS z opcjonalnym zaufaniem certyfikatowi.
# Wywołanie z katalogu repozytorium
# bash deploy/start-macos.sh [--trust]
# Wymaga Docker Desktop, .env i zależności scraper/requirements.txt. Wywołuje tę samą
# komendę importu przez API co README (bezpieczna także dla istniejącej instalacji),
# a --trust dodaje wygenerowany certyfikat do pęku kluczy bieżącego użytkownika.
# Katalog TLS pochodzi z .env (TLS_CERT_DIR), tak samo jak w imporcie.
set -euo pipefail

trust=false
case "${1:-}" in
    --trust) trust=true ;;
    '') ;;
    *) echo "Użycie: $0 [--trust]" >&2; exit 1 ;;
esac
[[ $# -le 1 ]] || { echo "Użycie: $0 [--trust]" >&2; exit 1; }
[[ "$(uname -s)" = Darwin ]] || { echo 'Ten skrypt jest przeznaczony dla macOS.' >&2; exit 1; }
repo_dir=$(cd "$(dirname "$0")/.." && pwd)
cd "$repo_dir"
command -v docker >/dev/null || { echo 'Zainstaluj i uruchom Docker Desktop.' >&2; exit 1; }
docker compose version >/dev/null
docker info >/dev/null
[[ -f .env ]] || { echo 'Skopiuj .env.example do .env i uzupełnij hasła.' >&2; exit 1; }
# Ta sama kolejność co w imporcie: niepusta wartość z .env, a w jej braku środowisko.
env_cert_dir=$(sed -n 's/^TLS_CERT_DIR=//p' .env | tail -n 1 | tr -d '\r"'"'")
export TLS_CERT_DIR="${env_cert_dir:-${TLS_CERT_DIR:-}}"
[[ "$TLS_CERT_DIR" = /* ]] || { echo 'Ustaw w .env bezwzględną ścieżkę TLS_CERT_DIR.' >&2; exit 1; }
python_bin="$repo_dir/.venv/bin/python"
[[ -x "$python_bin" ]] || python_bin=python3
"$python_bin" scraper/import_catalog.py --bootstrap --resume
if "$trust"; then
    # Zaufanie dotyczy konta bieżącego użytkownika i wymaga natywnego pęku kluczy.
    security add-trusted-cert -r trustRoot -k "$HOME/Library/Keychains/login.keychain-db" \
        "$TLS_CERT_DIR/localhost.crt"
fi
