#!/bin/bash
# Lecture seule : ventes et sessions supprimées sur cette caisse après leur
# envoi, sans que le Central en ait été prévenu (suppressions faites avant la
# mise à jour). Les ventes « completed » y restent dans le chiffre d'affaires.
#
#   sudo bash /opt/pos/pos/verifier-suppressions.sh
set -euo pipefail

cd "${POS_DIR:-$(cd "$(dirname "$0")" && pwd)}"
docker compose exec -T db sh -c 'PGOPTIONS="-c default_transaction_read_only=on" psql -q -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"' <<'SQL'
-- valable avant et après l'ajout de la table deleted_records
SELECT to_regclass('deleted_records') IS NOT NULL AS suivi \gset
\if :suivi
  \set signalees 'SELECT resource, (record->>\'id\')::bigint AS id FROM deleted_records'
\else
  \set signalees 'SELECT NULL::text AS resource, NULL::bigint AS id WHERE false'
\endif

\echo 'Ventes supprimées encore comptées au Central'
SELECT to_char(created_at, 'YYYY-MM') AS mois, status AS statut, count(*) AS ventes, sum(final_amount) AS montant_ar
FROM sales s
WHERE deleted_at IS NOT NULL AND synced_at IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM (:signalees) d WHERE d.resource = 'deleted_sales' AND d.id = s.id)
GROUP BY 1, 2 ORDER BY 1, 2;

\echo 'Sessions supprimées encore affichées au Central'
SELECT to_char(opened_at, 'YYYY-MM') AS mois, count(*) AS sessions
FROM cash_register_sessions s
WHERE deleted_at IS NOT NULL AND synced_at IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM (:signalees) d WHERE d.resource = 'deleted_cash_register_sessions' AND d.id = s.id)
GROUP BY 1 ORDER BY 1;
SQL
