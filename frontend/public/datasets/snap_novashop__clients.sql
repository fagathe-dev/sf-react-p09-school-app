-- ============================================================================
-- TP DE6 c04 — snapshots/snap_novashop__clients.sql (squelette à compléter)
-- Projet dbt NovaShop (dbt-postgres ou dbt-duckdb) — données fictives.
-- ============================================================================

{% snapshot snap_novashop__clients %}

{{
    config(
      target_schema='snapshots',
      unique_key='client_id',
      strategy='timestamp',
      updated_at='updated_at'
    )
}}

-- TODO : sélectionnez les colonnes utiles depuis la source raw.clients
--        (client_id, email, nom, ville, segment, updated_at).
select
    client_id,
    updated_at
from {{ source('novashop_raw', 'clients') }}

{% endsnapshot %}

{#
  Scénario de test (à exécuter dans psql ENTRE deux « dbt snapshot ») :

    UPDATE raw.clients
       SET ville = 'Bordeaux', updated_at = now()
     WHERE client_id = 'C0001';

  Puis : dbt snapshot
  Vérification attendue : 2 lignes pour C0001 dans snapshots.snap_novashop__clients
  (l'ancienne avec dbt_valid_to renseigné, la nouvelle avec dbt_valid_to NULL).

    select client_id, ville, dbt_valid_from, dbt_valid_to
      from snapshots.snap_novashop__clients
     where client_id = 'C0001'
     order by dbt_valid_from;
#}
