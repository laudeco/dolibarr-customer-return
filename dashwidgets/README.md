# DashWidgets — widgets configurables pour le tableau de bord Dolibarr

Module Dolibarr (≥ 13, PHP ≥ 7.0) qui permet à l'administrateur de créer des widgets affichés
sur la page d'accueil (tableau de bord), chargés **en asynchrone**.

## Installation

1. Copier le dossier `dashwidgets/` dans `htdocs/custom/` de Dolibarr.
2. *Accueil → Configuration → Modules* : activer **Widgets de tableau de bord**.
3. Configuration du module (roue crantée) : liste des widgets, bouton **Nouveau widget**.

Les widgets actifs sont ajoutés à l'accueil pour tous les utilisateurs. Un utilisateur qui a déjà personnalisé
son accueil peut les ajouter via *Personnaliser* (bas de la page d'accueil). Le droit
**« Voir les widgets sur le tableau de bord »** contrôle l'accès aux données (les admins l'ont toujours).

## Un widget

| Propriété | Valeurs |
|---|---|
| Titre | texte |
| Type | voir « Types de widgets » ci-dessous |
| Actif | oui / non |
| Données | mode **visuel** ou mode **requête SQL** |

Techniquement, chaque widget actif est enregistré comme une *box* Dolibarr (`llx_boxes_def`, fichier
`box_dashwidgets.php@dashwidgets`, note `widget_<id>`). La box n'affiche qu'un emplacement; `js/dashwidgets.js`
appelle ensuite `ajax/widget_data.php?id=<id>` (JSON) et dessine le widget (Chart.js fourni par Dolibarr pour les graphiques).

### Mode 1 — Visuel

* Choix d'un **type de données** : tiers, produits, devis clients, commandes clients, factures clients,
  devis fournisseurs, commandes fournisseurs, factures fournisseurs, projets… et ceux ajoutés par d'autres modules (voir *Hook*).
  Chaque type vient avec **ses tables** (ex. commandes : commande, société, utilisateur, lignes, produit); une table jointe
  n'est ajoutée à la requête que si l'un de ses champs est utilisé.
* **Colonnes** : champ, nom de colonne, fonction d'agrégation (nombre, nombre distinct, somme, moyenne, min, max),
  regroupement de dates (année / mois / jour), colonne « lien » (génère automatiquement `<colonne>_url`).
* **Filtres** illimités : `=`, `≠`, `>`, `≥`, `<`, `≤`, contient, dans la liste, est vide, N derniers/prochains jours, ce mois, cette année.
* Tri et limite.
* À l'enregistrement, le module génère une **vue SQL** `llx_dashwidgets_v<id>`; le widget lit cette vue.
  Aucun SQL libre n'est saisi : champs et opérateurs sont validés par liste blanche, les valeurs typées et échappées.

### Mode 2 — Requête SQL

Une seule requête `SELECT` (pas de `;`, pas de commentaires, pas de `INTO`, `SLEEP`, `FOR UPDATE`…), revalidée à chaque exécution.
Utiliser `llx_` comme préfixe; variables `__ENTITY__` et `__USER_ID__`. Mode réservé aux administrateurs.

### Types de widgets et colonnes attendues

| Type | Données attendues de la requête |
|---|---|
| **Graphiques** : barres `bar`, barres horizontales `hbar`, barres empilées `stacked`, courbes `line`, aires `area`, camembert `pie`, anneau `doughnut` | au choix dans la fiche : **colonne X** (libellés) et **colonne(s) Y** (valeurs). Plusieurs séries en barres/empilées/courbes/aires, une seule en camembert/anneau |
| **KPI** `kpi` | 1 ligne ; la 1re colonne est la valeur. Unité, décimales, seuils de couleur (vert/orange/rouge) |
| **KPI avec tendance** `kpi_trend` | 1 ligne ; 1re colonne = valeur actuelle, 2e = période précédente → flèche et variation en % |
| **Jauge** `gauge` | 1re colonne = valeur, 2e (optionnelle) = objectif, sinon champ « Objectif » ; % de progression, seuils en % |
| **Compteurs** `counters` | 1 ligne ; chaque colonne devient un compteur (libellé = nom de colonne) |
| **Liste** `list` | **une seule colonne**, ou deux si la seconde se termine par `_url` |
| **Top N** `topn` | 2 colonnes (libellé, valeur) dans l'ordre de la requête, mini-barres proportionnelles ; `<libellé>_url` rend le libellé cliquable |
| **Tableau** `table` | toutes les colonnes. Recherche, tri par colonne, format automatique des nombres/dates et couleurs conditionnelles (règles « colonne, opérateur, valeur, couleur ») configurables |
| **Tableau croisé** `pivot` | 3 colonnes (ligne, colonne, valeur) ; valeurs répétées additionnées, totaux par ligne et par colonne |
| **Raccourcis** `shortcuts` | pas de requête : boutons « libellé + lien » saisis dans la fiche |

Pour tous les types sauf les raccourcis, `xxx_url` transforme la colonne `xxx` en lien (tableau, KPI, compteurs, top N…).
Chaque widget a une option d'**actualisation automatique** (en secondes, minimum 10, suspendue quand l'onglet est masqué).

Seuils : « plus haut = mieux » → rouge sous le seuil critique, orange sous le seuil d'alerte ; « plus bas = mieux » → l'inverse.

Les liens (`_url`) acceptent un chemin relatif à Dolibarr commençant par `/` (ex. `/commande/card.php?id=12`) ou une URL `http(s)://`;
tout autre schéma (`javascript:`…) est ignoré.

Le bouton **Tester la requête** de la fiche valide la configuration, affiche les 20 premières lignes et charge les colonnes
disponibles pour les axes X/Y. L'enregistrement est refusé tant que la requête n'est pas valide pour le type choisi.

## Hook : ajouter des types de données depuis un autre module

Dans le descripteur de l'autre module :

```php
$this->module_parts = array('hooks' => array('data' => array('dashwidgetsdatatypes'), 'entity' => '0'));
```

Classe `class/actions_monmodule.class.php` :

```php
class ActionsMonModule
{
	public function addDashWidgetDataTypes($parameters, &$object, &$action, $hookmanager)
	{
		// $object est le DashWidgetRegistry
		$object->addType('monmodule_dossier', array(
			'label' => 'Dossiers',                 // clé de traduction ou texte
			'module' => 'monmodule',               // optionnel : module qui doit être actif
			'entity_field' => 'd.entity',          // optionnel : filtre multi-société sur la table principale
			'tables' => array(                     // "ses tables"
				'd' => array('table' => 'monmodule_dossier', 'main' => true, 'label' => 'Dossiers'),
				's' => array('table' => 'societe', 'on' => 's.rowid = d.fk_soc', 'label' => 'Tiers'),
			),
			'fields' => array(                     // champs "alias.colonne" ; types : int, num, string, date
				'd.rowid'  => array('label' => 'Id', 'type' => 'int'),
				'd.ref'    => array('label' => 'Réf.', 'type' => 'string', 'url' => array('/custom/monmodule/card.php?id=', 'd.rowid')),
				'd.amount' => array('label' => 'Montant', 'type' => 'num'),
				'd.datec'  => array('label' => 'Création', 'type' => 'date'),
				's.nom'    => array('label' => 'Tiers', 'type' => 'string'),
			),
		));
		return 0;
	}
}
```

Une table jointe qui dépend d'une autre déclare `'requires' => array('alias')` (et doit être déclarée après elle).

## Tests

`php test/run_tests.php` : tests autonomes (constructeur de requêtes, validation SQL, colonnes par type, URLs, payloads).

## Limites connues

* Développé sans instance Dolibarr à disposition : la logique pure est testée (voir ci-dessus), mais le module n'a **pas encore été
  activé sur un vrai Dolibarr**. À valider : insertion des boxes (`llx_boxes_def` / `llx_boxes`), noms de colonnes de la version
  de Dolibarr utilisée pour les types de données du cœur, chemin de Chart.js (`includes/nnnick/chartjs/dist/chart.min.js`;
  à défaut les graphiques s'affichent en tableau).
* Colonne `options` ajoutée à la table des widgets (JSON) : si une version précédente du module était déjà installée,
  désactiver puis réactiver le module après avoir exécuté `ALTER TABLE llx_dashwidgets_widget ADD COLUMN options mediumtext;`.
* Les vues et les dates relatives utilisent la syntaxe MySQL/MariaDB (adaptation PostgreSQL prévue mais non testée).
* Le filtre multi-société est figé à la création de la vue (entité courante).
