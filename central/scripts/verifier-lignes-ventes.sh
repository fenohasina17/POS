#!/bin/bash
# Lecture seule : ventes dont les lignes reçues ne correspondent pas au total.
# Un écart positif = lignes supprimées sur la caisse mais encore comptées dans
# le rapport des produits.
#
#   ssh -t pos-prod 'sudo bash /opt/pos-central/central/scripts/verifier-lignes-ventes.sh'
set -euo pipefail

cd "$(dirname "$0")/.."
docker compose exec -T central_db sh -c 'PGOPTIONS="-c default_transaction_read_only=on" psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"' <<'SQL'
SELECT s.restaurant_id AS point_de_vente, to_char(s.remote_created_at, 'YYYY-MM') AS mois,
       count(*) AS ventes, sum(l.total - s.total_amount) AS ecart_ar
FROM remote_sales s
JOIN (SELECT terminal_id, sale_id_remote, sum(total) AS total
      FROM remote_order_lines o
      -- valable avant et après l'ajout de la colonne deleted_at
      WHERE to_jsonb(o) ->> 'deleted_at' IS NULL
      GROUP BY 1, 2) l
  ON l.terminal_id = s.terminal_id AND l.sale_id_remote = s.remote_id
WHERE abs(l.total - s.total_amount) >= 1
GROUP BY 1, 2 ORDER BY 1, 2;
SQL
