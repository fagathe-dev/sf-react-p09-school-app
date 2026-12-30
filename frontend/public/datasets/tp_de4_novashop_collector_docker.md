# TP synthèse DE4 — Conteneuriser et tester le collecteur NovaShop

> NovaShop est une entreprise fictive. Toutes les données sont synthétiques (aucune donnée personnelle réelle).

## Contexte

L'équipe Data de NovaShop récupère chaque nuit les commandes du site via une API paginée. Le script historique
(`collector_novashop_skeleton.py`) tourne sur le poste d'un développeur : pas de tests, pas de conteneur, secrets
dans le code. Vous livrez le dépôt `novashop-collector`, prêt à cloner et à lancer en une commande.

## Arborescence attendue

```text
novashop-collector/
├── src/
│   ├── __init__.py
│   ├── config.py        # lecture de l'environnement (aucune valeur secrète par défaut)
│   ├── models.py        # modèle Pydantic Order (prix, quantités, dates validés)
│   ├── extract.py       # générateur paginé, timeout=(5, 30), backoff sur 429 / 5xx
│   ├── transform.py     # fonctions pures (aucun effet de bord)
│   ├── load.py          # chargement par paquets (chunks) dans PostgreSQL
│   └── main.py          # point d'entrée : python -m src.main [--dry-run]
├── tests/test_collector.py   # 10 tests, aucun appel réseau réel (monkeypatch)
├── scripts/run_collect.sh    # set -euo pipefail, chmod 750
├── .github/workflows/ci.yml  # ruff + mypy + pytest + docker build
├── Dockerfile                # multi-stage, utilisateur non-root uid 1000 (appuser)
├── .dockerignore
├── compose.yaml              # collector + postgres:16-alpine
├── .env.example
└── pyproject.toml
```

## Contraintes du `compose.yaml`

| Élément | Exigence |
| --- | --- |
| Base de données | image `postgres:16-alpine`, `healthcheck` avec `pg_isready`, volume nommé `pg_data` |
| Collecteur | démarre seulement quand la base est saine (`depends_on: condition: service_healthy`) |
| Ressources | `mem_limit: 512m` sur le collecteur |
| Secrets | uniquement via `.env` (jamais dans l'image ni dans Git) |

## Recette

```bash
cp .env.example .env
docker compose up --build --abort-on-container-exit
docker compose up -d db
docker compose exec db psql -U novashop -d novashop -c "SELECT COUNT(*) FROM raw_orders;"
docker compose run --rm collector id      # attendu : uid=1000(appuser)
```

## Critères de validation

- [ ] Un second `docker compose up` ne plante pas et ne duplique pas les commandes.
- [ ] Les données survivent à `docker compose down` (volume nommé).
- [ ] `docker images` montre une image finale légère (sans compilateurs ni cache pip).
- [ ] Les checks CI sont verts sur la Pull Request.
- [ ] Aucun `print()`, aucun `except: pass`, aucun secret versionné.

## Livrables

1. Le lien du dépôt (ou une archive) avec l'historique Git.
2. Une capture des checks CI verts et de `docker images`.
