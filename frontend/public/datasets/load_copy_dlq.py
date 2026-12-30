"""Chargement COPY + DLQ + watermark (TP DE6 c02) — générateur de données + squelette à compléter.

1. Générer le fichier d'entrée (50 000 lignes dont 50 volontairement cassées) :
       python load_copy_dlq.py generate orders_50k.csv
   Test du circuit-breaker (2 000 lignes cassées) :
       python load_copy_dlq.py generate orders_cb.csv --broken 2000
2. Implémenter load() : COPY FROM STDIN dans une table TEMP, rejets dans raw.quarantine_orders,
   MERGE INTO raw.orders, mise à jour de meta.watermarks — le tout dans UNE transaction.

Prérequis pour l'étape 2 : PostgreSQL 16 (Docker) + pip install "psycopg[binary]".
"""
from __future__ import annotations

import argparse
import csv
import random
from datetime import datetime, timedelta
from pathlib import Path

HEADER = ["order_id", "customer_id", "ordered_at", "status", "amount_ht", "updated_at"]
CIRCUIT_BREAKER_RATIO = 0.01  # au-delà de 1 % de rejets : ROLLBACK, watermark inchangé


def generate(path: Path, rows: int = 50_000, broken: int = 50, seed: int = 2026) -> None:
    rnd = random.Random(seed)
    broken_ids = set(rnd.sample(range(1, rows + 1), broken))
    start = datetime(2026, 11, 1)
    with path.open("w", encoding="utf-8", newline="") as f:
        w = csv.writer(f)
        w.writerow(HEADER)
        for i in range(1, rows + 1):
            ts = start + timedelta(seconds=rnd.randint(0, 30 * 86_400))
            row = [f"O{i:07d}", f"C{rnd.randint(1, 9_000):05d}", ts.isoformat(sep=" "), rnd.choice(["paid", "shipped", "cancelled"]),
                   f"{rnd.uniform(5, 900):.2f}", (ts + timedelta(hours=rnd.randint(0, 48))).isoformat(sep=" ")]
            if i in broken_ids:
                kind = rnd.choice(["amount", "date", "columns", "empty_id"])
                if kind == "amount":
                    row[4] = rnd.choice(["12,50", "N/A", "-", "1e9999"])
                elif kind == "date":
                    row[2] = rnd.choice(["31/02/2026", "2026-13-01 10:00:00", "hier"])
                elif kind == "columns":
                    row = row[:4]
                else:
                    row[0] = ""
            w.writerow(row)


def load(path: Path, dsn: str) -> None:
    """TODO : implémentez le chargement transactionnel.

    with psycopg.connect(dsn) as conn, conn.cursor() as cur:
        1. CREATE TEMP TABLE stg_tmp (...) ON COMMIT DROP
        2. lire le CSV, valider chaque ligne (Python) : valides -> cur.copy('COPY stg_tmp (...) FROM STDIN'),
           invalides -> liste de rejets (ligne brute + motif)
        3. si rejets / total > CIRCUIT_BREAKER_RATIO : lever une exception (ROLLBACK, watermark inchangé)
        4. INSERT INTO raw.quarantine_orders (rejets) ; MERGE INTO raw.orders USING stg_tmp ...
        5. UPDATE meta.watermarks SET last_updated_at = (SELECT max(updated_at) FROM stg_tmp) WHERE source = 'orders'
    """
    raise NotImplementedError("À implémenter (étape 2 du TP)")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sub = parser.add_subparsers(dest="command", required=True)
    g = sub.add_parser("generate", help="générer le CSV d'entrée")
    g.add_argument("path", type=Path)
    g.add_argument("--rows", type=int, default=50_000)
    g.add_argument("--broken", type=int, default=50)
    ld = sub.add_parser("load", help="charger le CSV dans PostgreSQL")
    ld.add_argument("path", type=Path)
    ld.add_argument("--dsn", default="postgresql://novashop@localhost:5432/novashop")
    args = parser.parse_args()
    if args.command == "generate":
        generate(args.path, args.rows, args.broken)
        print(f"{args.path} généré ({args.rows} lignes dont {args.broken} cassées)")
    else:
        load(args.path, args.dsn)
