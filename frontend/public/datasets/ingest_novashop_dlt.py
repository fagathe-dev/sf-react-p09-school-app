"""Premier pipeline dlt NovaShop (TP DE6 c01) — squelette à compléter.

Installation : pip install "dlt[duckdb]"   (ou "dlt[postgres]")
Lancement    : python ingest_novashop_dlt.py   (deux fois : aucun doublon attendu)

La source ci-dessous simule une API paginée qui renvoie des commandes avec un sous-objet `customer`
et une liste `items` : observez les tables enfants que dlt crée automatiquement (orders__items...).
"""
from __future__ import annotations

import random
from collections.abc import Iterator
from datetime import date, timedelta

PAGE_SIZE = 50
TOTAL_ORDERS = 230


def fake_api_page(page: int) -> list[dict]:
    """Une page de l'API fictive (déterministe : mêmes données à chaque exécution)."""
    rnd = random.Random(page)
    start = (page - 1) * PAGE_SIZE
    orders = []
    for order_id in range(start + 1, min(start + PAGE_SIZE, TOTAL_ORDERS) + 1):
        items = [
            {"sku": f"NS-MOB-{rnd.randint(1, 40):04d}", "qty": rnd.randint(1, 3), "unit_price_ht": round(rnd.uniform(9, 450), 2)}
            for _ in range(rnd.randint(1, 3))
        ]
        orders.append({
            "order_id": order_id,
            "ordered_at": (date(2026, 11, 1) + timedelta(days=order_id % 30)).isoformat(),
            "status": rnd.choice(["paid", "paid", "shipped", "cancelled"]),
            "customer": {"id": f"C{rnd.randint(1, 80):04d}", "segment": rnd.choice(["B2C", "B2B"]), "city": rnd.choice(["Lyon", "Paris", "Nantes"])},
            "items": items,
            "total_ht": round(sum(i["qty"] * i["unit_price_ht"] for i in items), 2),
        })
    return orders


def orders() -> Iterator[dict]:
    """Générateur paginé : s'arrête à la première page vide."""
    page = 1
    while batch := fake_api_page(page):
        yield from batch
        page += 1


if __name__ == "__main__":
    # TODO 1 : import dlt et création du pipeline (pipeline_name='novashop', destination='duckdb', dataset_name='raw')
    # TODO 2 : pipeline.run(orders(), table_name='orders', write_disposition='merge', primary_key='order_id')
    # TODO 3 : afficher le résultat du chargement puis lister les tables créées
    print(sum(1 for _ in orders()), "commandes disponibles dans la source fictive")
