#!/usr/bin/env bash
# scripts/run_collect.sh — wrapper d'exécution du collecteur NovaShop (TP DE4 c03), squelette à compléter.
# Installation : chmod 750 scripts/run_collect.sh
# Tests attendus : un cas succès (exit 0) et un cas échec simulé (exit 1).

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"
LOG_DIR="${PROJECT_DIR}/logs"
LOG_FILE="${LOG_DIR}/collect_$(date +%Y%m%d).log"

log() {
  # TODO : préfixer chaque message par un horodatage ISO 8601 (date -Iseconds)
  echo "$*"
}

on_error() {
  # TODO : journaliser la ligne ($1) et la commande en échec, puis sortir en code 1
  log "ERREUR"
}
trap 'on_error $LINENO' ERR

mkdir -p "$LOG_DIR"

# TODO : charger .env s'il existe (sans afficher les secrets)

log "Début de la collecte"
# TODO : lancer « python -m src.main » en redirigeant la sortie : >> "$LOG_FILE" 2>&1

# Contrôle rapide d'un export JSON (exemple de one-liner jq à adapter) :
#   jq '[.orders[] | select(.status == "paid")] | length' export.json

log "Fin de la collecte"
