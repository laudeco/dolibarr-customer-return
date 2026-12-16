# CustomerReturn — détail des OF et avoirs de retour client

Module Dolibarr (≥ 18, PHP ≥ 7.1, modules Commandes, Factures, Stock ; MRP pour la partie OF).

## Installation

1. Copier le dossier `customerreturn/` dans `htdocs/custom/`.
2. *Accueil → Configuration → Modules* : activer **Retours clients et détail des OF**.
3. Configuration (roue crantée) : affichage du bloc OF sur les fiches, entrepôt des retours par défaut.

## 1. Détail des ordres de fabrication (OF)

Sur les fiches **commande client**, **facture client / avoir** et **expédition**, un bloc « Ordres de fabrication »
s'affiche au-dessus des « Objets liés » : réf. OF, produit fabriqué, quantité, lots produits, composants consommés
(produit, lot, quantité), statut. Un onglet **Fabrication** (commande, facture, avoir) donne le détail complet par OF
(produit / consommé / à consommer, lots, entrepôts, projet).

Un OF est rattaché à la pièce quand :

* il est lié à la pièce ou à sa commande dans « Objets liés », **ou**
* il a produit un lot expédié pour la commande (cas des kits fabriqués par BOM → OF : le lot du kit est produit par l'OF, puis expédié).

Pour une facture, on remonte aux commandes liées ; pour un avoir, aussi aux commandes de la facture d'origine.
Droit requis : lecture MRP.

## 2. Avoir client depuis un inventaire de retour

Flux :

1. Commande → onglet **Retours** → **Nouvel inventaire de retour** : crée un inventaire brouillon libellé avec la réf. de la commande,
   dans l'entrepôt des retours configuré, et le lie à la commande.
2. Valider l'inventaire, compter ce que le client a rendu (lots compris).
3. Inventaire → onglet **Avoir client** : la commande est retrouvée (lien, sinon libellé = réf. commande, sinon saisie de la réf.),
   aperçu des lignes, bouton **Générer l'avoir**.

Règles de l'avoir :

* **Quantité rendue** = quantité comptée − quantité attendue (`qty_view − qty_stock`), seulement si positive. Dans un entrepôt de retours vide, c'est la quantité comptée.
* **Prix** : celui de la ligne de commande du produit (prix, remise, TVA) ; à défaut (composant d'un kit) le prix de vente du produit pour ce client.
* Avoir **brouillon**, pour le client de la commande, **sur le projet de la commande**, en correction de la dernière facture validée de la commande
  (ou sans facture d'origine si `INVOICE_CREDIT_NOTE_STANDALONE` est activé). Description de ligne : lots rendus.
* Liens créés : commande ↔ inventaire, commande ↔ avoir, inventaire ↔ avoir. Un seul avoir par inventaire.
* L'inventaire doit être validé (en cours) ou clôturé. Droits : lecture stock/inventaire pour voir, création de factures pour générer.

L'onglet **Retours** de la commande montre aussi le bilan **livré / rendu / consommé** par produit : les kits fabriqués sont remplacés
par leurs composants consommés dans l'OF, au prorata des lots expédiés (ex. OF de 10 kits, 4 expédiés → 40 % des composants).

## Tests

```
php customerreturn/test/run_tests.php
```

Logique pure + requêtes SQL du module sur une base SQLite en mémoire (colonnes Dolibarr utilisées).
