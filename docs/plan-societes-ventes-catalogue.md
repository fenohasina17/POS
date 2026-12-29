# Plan : ventes et catalogue par société

Suite de la PR #105 (nom, logo et couleurs par société), à fusionner avant ce travail.

## Décisions

- **Catalogue** : un seul catalogue au Central ; pour chaque produit, on choisit les sociétés qui le vendent. Les produits actuels restent vendus partout.
- **Prix** : un prix commun, plus un prix facultatif par société.
- **Accès** : l'admin voit tout. Un lecteur peut être limité à certaines sociétés. Les comptes actuels gardent leur accès complet.
- **Historique** : une vente reste à la société du moment où elle a été faite.

## Partie 1 — Ventes et accès (Central seulement) — réalisée

Ajouts décidés pendant la réalisation :
- Lignes et paiements suivent la date de leur vente, mouvements et écarts de caisse celle de leur session.
- Un rattachement fait par erreur se corrige depuis l'écran « Sociétés » : les ventes de la dernière période suivent.
- Le sélecteur de société est unique, en haut de l'écran, et vaut pour toutes les pages.

### Rattacher chaque vente à sa société
- Garder l'historique daté des rattachements : point de vente, société, début, fin. L'écran « Sociétés » continue de fonctionner comme avant.
- Ajouter `company_id` aux ventes, lignes, paiements, sessions et mouvements de caisse reçus.
- Le calculer d'après la **date de la vente**, pas la date de réception : une caisse hors connexion peut envoyer ses ventes après un changement de société.
- Le remplir aussi dans l'import d'historique. Un renvoi de la même vente redonne la même société.
- Hypothèse : le premier rattachement d'un point de vente couvre toutes ses ventes passées. Sans rattachement, la vente apparaît sous « Sans société ».
- Une société qui a des ventes s'archive au lieu d'être supprimée.

### Filtrer et limiter
- Un sélecteur de société sur le tableau de bord, les ventes, sessions, vendeurs, produits, points de vente, terminaux, prix, alertes et exports.
- La limite d'accès est appliquée par le serveur, à un seul endroit, sur toutes ces routes. Elle couvre aussi le détail d'une vente et d'un terminal, et les compteurs d'alertes.
- Un lecteur limité ne voit pas « Sans société ». Un lecteur limité à zéro société ne voit rien.
- Réserver à l'admin l'ajout et la suppression d'un terminal et le renouvellement de sa clé : aujourd'hui, tout compte connecté peut le faire.
- Le canal temps réel est public et annonce l'activité de tous les points de vente (sans montants) : le rendre privé et filtré.

### Contrôles
- Les totaux sans filtre sont identiques avant et après la migration, sur une copie de test.
- La somme des sociétés et de « Sans société » égale le total général.
- Un test parcourt chaque route de lecture avec un lecteur limité et vérifie qu'aucune donnée d'une autre société ne sort.
- Vente faite avant un changement de société, reçue après : elle reste à l'ancienne.

## Partie 2 — Catalogue et prix (Central puis caisses) — réalisée

Précisions apportées pendant la réalisation :
- Un point de vente sans société ne vend que les produits de « toutes les sociétés », au prix commun.
- Le prix fixé par un gérant dans une catégorie modifiable est gardé si la caisse change de société.
- L'écran « Prix par point de vente » signale en rouge une caisse qui n'applique pas encore le réglage de sa société.
- Un lecteur limité ne voit pas les produits réservés aux autres sociétés.
- Les catégories sans produit à vendre ne sont plus affichées sur les écrans de vente.

### Central
- Par produit : « toutes les sociétés » (par défaut) ou une liste, et un prix facultatif par société.
- La caisse envoie son point de vente en demandant le catalogue. Le Central répond avec les produits de sa société, à son prix, et la liste des produits **à retirer**.
- Une caisse ancienne, qui n'envoie rien, reçoit le catalogue complet au prix commun, comme aujourd'hui.
- L'import Excel ne change que le prix commun ; il n'efface ni les sociétés ni leurs prix.
- L'écran « Prix par point de vente » compare chaque caisse au prix de sa société.

### Caisse
- Un produit à retirer est détaché du point de vente, jamais supprimé : supprimer un produit effacerait les lignes de ses anciennes ventes.
- Seuls les produits nommés par le Central sont retirés. Une réponse vide ou incomplète ne retire rien, et un produit créé sur la caisse n'est pas touché.
- Une commande déjà ouverte avec un produit retiré reste encaissable.
- Un produit retiré n'est plus compté dans les prix envoyés au Central. S'il revient, il retrouve son réglage local.
- La règle prix fixe / modifiable reste la même ; le prix de référence devient celui de la société.
- Les écrans ouverts sont prévenus aussi quand un produit est retiré.

### Contrôles
- Sans société ni réglage, le catalogue reçu par la caisse est identique à celui d'aujourd'hui.
- Ancienne caisse avec nouveau Central, et nouvelle caisse avec ancien Central.
- Retrait puis retour d'un produit, avec ventes passées, commande ouverte et prix local.

## Livraison

Une PR par partie, dans cet ordre. Aucun calcul ni montant de vente ne change.

1. PR #105 : fusion et déploiement.
2. Partie 1 : sauvegarde de la base, puis Central seul.
3. Partie 2 : Central, puis caisses une par une. Ne limiter un produit ou fixer un prix par société qu'une fois les caisses concernées à jour.
