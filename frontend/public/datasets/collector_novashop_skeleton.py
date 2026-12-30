"""Collecteur NovaShop — VERSION HÉRITÉE À REFACTORISER (TP DE4 c01).

Ce script « plat » fonctionne... la plupart du temps. Votre mission : le découper en package
src/ (config.py, models.py, extract.py, main.py) en corrigeant TOUS les défauts signalés « DÉFAUT ».

L'API est fictive (domaine réservé example.com) : utilisez --dry-run ou un serveur de bouchon local.
"""
import json
import sys
import time

import requests

API_URL = "https://api.novashop.example.com/v1/orders"   # DÉFAUT : configuration en dur
TOKEN = "colle-ton-token-ici"                            # DÉFAUT : secret dans le code (à lire depuis l'environnement)

all_orders = []
page = 1
while True:
    try:
        # DÉFAUT : aucun timeout, aucun backoff sur 429 / 5xx
        r = requests.get(API_URL, params={"page": page, "per_page": 100}, headers={"Authorization": "Bearer " + TOKEN})
        data = r.json()
    except:  # noqa: E722 — DÉFAUT : exception avalée sans trace
        pass
        break
    if not data["orders"]:
        break
    for o in data["orders"]:
        # DÉFAUT : aucune validation (prix "12,50", quantités négatives, champs manquants)
        o["total_ht"] = float(str(o["total_ht"]).replace(",", "."))
        all_orders.append(o)  # DÉFAUT : tout est chargé en mémoire au lieu d'un générateur
    print("page", page, "ok")  # DÉFAUT : print() au lieu de logging horodaté
    page += 1
    time.sleep(0.2)

with open("orders.json", "w") as f:  # DÉFAUT : encodage implicite, chemin relatif en dur
    json.dump(all_orders, f)

print("terminé :", len(all_orders), "commandes")
sys.exit()  # DÉFAUT : code retour toujours 0, même en cas d'échec
