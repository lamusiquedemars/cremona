# Plan de développement — conformité Super PDP (#26)

État au 2 janvier 2027. Ce chantier vise une solution compatible connectée à
une plateforme agréée, sans revendiquer une immatriculation de Cremona.
Référence de travail provisoire : `999ea5270f26b0d284493cf7fb88c8b495ec40fc`.
Cette base préserve le correctif PDF et diverge de `main` et de la branche
pilote ; son intégration ultérieure reste à résoudre. Aucune hypothèse sur le
commit effectivement déployé.

## Ordre et critères de passage

1. **Preuves et sécurité des brouillons.** Tenir la matrice ci-dessous ; éviter
   de qualifier un paiement comme prêt sur la seule présence d'un événement.
   Les brouillons créés ou recalculés restent à compléter tant que la règle
   fiscale n'est pas modélisée. Les lignes déjà enregistrées ne sont pas migrées.
2. **Contrat fiscal et fournisseur.** Obtenir l'OpenAPI versionnée et confirmer
   les flux B2C, transactions, paiements, événements, corrections et garanties
   de déduplication et reprise. Faire valider les règles d'exigibilité et les
   cas hors champ ; aucune création de flux externe sur une hypothèse.
3. **Qualification.** Modéliser l'opération, le statut fiscal du client, le
   territoire, les catégories TVA, l'exigibilité et les dates. Bloquer les cas
   incomplets, distinguer non requis de non déterminé et garder une trace de la
   décision. Tester biens, services, mixte, France, international, B2C,
   franchise, hors champ, acompte et avoir.
4. **Cycle et rapprochement.** Après confirmation du contrat : brouillons,
   lots, retours, rejets, corrections, preuves immuables, doublons et reprises
   après réponse incertaine ; réutiliser les mécanismes de transmission et de
   réception existants. Séparer états locaux et accusés réglementaires.
5. **Montants (#6).** Définir les montants CII/PDF attendus avec la règle et le
   contrat, tester paiements avant et après génération, acomptes et avoirs ;
   corriger uniquement les écarts démontrés.
6. **Recette et mise en service.** Tester exclusivement en sandbox avec données
   fictives, sauvegarder les preuves anonymisées et leur version ; vérifier
   isolation, idempotence, conservation, export et réversibilité. Documenter
   les limites. Aucun déploiement ou test sur une facture réelle dans ce lot.

## Matrice initiale de preuves

| Exigence / responsable pressenti | Source | Existant / test | Preuve et écart | Suite |
| --- | --- | --- | --- | --- |
| Déterminer si un encaissement est déclarable — produit et validation fiscale | [BOFiP paiement](https://bofip.impots.gouv.fr/bofip/13901-PGP.html/identifiant%3DBOI-TVA-DECLA-20-30-60-20260930) | `queuePayment` produit un brouillon ; test unitaire du garde-fou | Un événement n'établit pas l'exigibilité ; qualification absente | Modèle fiscal et validation ; aucune conclusion automatique pour une facture réelle |
| B2C et international — produit/fiscaliste | [DGFiP](https://www.impots.gouv.fr/professionnel/je-decouvre-la-facturation-electronique) | `scope` utilise entreprise et pays | Classification insuffisante ; pas de recette complète | Qualifier statut, lieu, nature et exonération |
| API et doublons — intégration/Super PDP | [OpenAPI](https://www.superpdp.tech/openapi/) ; revue historique dans `facturation-super-pdp.md` | Aperçu et brouillons ; version historique `1.36.0.beta` | Version actuelle et contrat complet non vérifiés ; pas d'accusé de bout en bout | Obtenir spécification et confirmations ; tests sandbox fictifs |
| Émission et réception — intégration | Code à `999ea527` | Garde-fous, réconciliation, pagination, synchroniseur entrant | Fonctions présentes ; cycle, reprise et isolation restent à prouver | Auditer et recetter sans reconstruire |
| Montants — #6, produit/fiscaliste | EN 16931 et contrat à préciser | Solde courant différent du TTC : génération bloquée | Garde-fou testé, traitement complet des paiements et acomptes à définir | Définir règle et tester PDF/CII selon chronologie |
| Conservation et réversibilité — intégration/fournisseur | Contrat à obtenir | Conservation privée d'originaux entrants | Exhaustivité et engagements non établis | Vérifier export, durée, intégrité et restauration |

Les tests automatisés prouvent seulement les comportements qu'ils exécutent ;
ils ne prouvent ni conformité réglementaire ni acceptation par Super PDP.

## Avancement du premier garde-fou de conservation

Le recalcul des lignes de transaction et de paiement préserve désormais une
ligne portant un état autre qu'un brouillon, un identifiant distant, une date
de soumission ou d'accusé, une erreur ou une preuve d'aperçu. Une ligne sans
ces éléments reste recalculable ; le recalcul d'une ligne protégée renvoie la
ligne conservée, sans appliquer les nouvelles valeurs. Une transaction et un
verrou sur la ligne existante protègent les recalculs concurrents ; la
contrainte d'unicité reste le dernier garde-fou lors de créations simultanées.

Les nouveaux aperçus sont ajoutés à un historique dans l'instantané, y compris
l'aperçu historique lors du premier nouvel enregistrement. Après l'appel, un
verrou protège l'ajout et un contrôle refuse d'écraser un état ou des données
modifiés pendant la consultation. La fiche signale les changements détectés
sur certains champs source : montant, date, méthode et référence de paiement ;
montants, dates, devise, identité et TVA pour les transactions. Une source
absente ou un ancien instantané incomplet est signalé comme non vérifiable.
Ce contrôle ne compare pas l'ensemble des lignes ou règles fiscales.

Limites : il n'y a pas encore de versionnement complet des données source ni de
contrôle exhaustif de toutes les modifications. Les tests SQLite en mémoire
couvrent les recalculs séquentiels et des changements simulés pendant l'appel,
pas les verrouillages concurrents de MariaDB ni un véritable retour de
plateforme. Aucune ligne déjà existante n'est modifiée par ce développement
tant qu'il n'est pas déployé et exécuté.

## Qualification initiale des transactions

Les nouveaux brouillons de transaction restent eux aussi « à compléter » :
une fiche client ou un identifiant étranger ne démontrent ni le statut fiscal
du client ni la nature et le périmètre de l'opération. Les contrôles existants
sur les identifiants internationaux restent affichés. L'interface qualifie le
périmètre B2C ou international de provisoire. L'aperçu depuis un nouveau
brouillon est indisponible jusqu'à la conception d'un parcours de qualification
validé ; il n'existe pas encore d'action permettant de lever ce blocage.

Un formulaire permet désormais aux personnes autorisées à gérer la facturation
de déclarer la nature de l'opération, le statut TVA du destinataire et
l'exigibilité, avec une option « à déterminer » pour chaque réponse. Chaque
saisie crée une entrée datée et attribuée à son auteur ; les précédentes sont
conservées et visibles sur la fiche. Ces déclarations n'établissent aucune
obligation fiscale, ne modifient pas l'instantané du rapport et ne lèvent pas
le blocage : la validation de la règle et le parcours de décision restent à
concevoir. Une nouvelle table est nécessaire ; sa migration n'a pas été
exécutée en production et sa recette MariaDB reste à faire.

Le suivi prépare maintenant aussi un brouillon non transmissible pour les
règlements de factures classées B2B France. La présence d'un brouillon ne
signifie pas qu'un paiement est à déclarer. La ventilation par taux n'est plus
estimée avec un taux moyen ; elle reste vide jusqu'à validation d'une règle de
répartition adaptée. Les lignes historiques ne sont ni modifiées ni
automatiquement requalifiées.

La [DGFiP](https://www.impots.gouv.fr/sites/default/files/media/1_metier/2_professionnel/EV/2_gestion/290_facturation_electronique/fiches_reforme/fiche-e-invoicing.pdf)
indique notamment la catégorie de l'opération (biens, services ou mixte). Les
extraits indexés de l'[OpenAPI Super PDP](https://www.superpdp.tech/openapi/)
mentionnent des règles de paiement liées notamment aux factures de services et
à l'option pour les débits. Ces indications ne constituent pas une recette.

## Contrat fournisseur relu le 2 janvier 2027

La [spécification OpenAPI complète](https://api.superpdp.tech/openapi/superpdp.json)
accessible publiquement indique la version **1.45.0.beta**, notes du 15 décembre
2026. C'est une lecture documentaire, sans connexion à un compte ni envoi :

- `GET /v1.beta/ereportings/preview` renvoie un XML en `200` ou aucun contenu
  en `204`, et non un objet JSON. L'aperçu porte sur une période et un rôle ;
  il ne prouve ni déclaration, ni réception, ni rattachement d'une ligne locale.
- Le schéma de création de paiement B2C demande une date et des sous-totaux ;
  `invoice_event_id` apparaît en lecture sur la réponse, et n'est pas un champ
  obligatoire de création. Le brouillon local ne sélectionne donc plus le dernier
  événement de facture comme s'il s'agissait nécessairement du paiement ; il
  n'est pas un contrat de soumission.
- `external_id` permet la déduplication des quatre types de données d'e-reporting
  par entreprise ; un doublon n'est pas renvoyé dans la réponse de création. Cela
  ne dispense pas de confirmer le rapprochement et la reprise après réponse perdue.
- La plateforme décrit l'agrégation et la transmission programmée des données
  créées selon le régime configuré. Créer une donnée n'est donc pas un simple
  aperçu. Ne pas appeler les routes de création ou de transmission pour tester
  des factures réelles. La correspondance avec les données issues d'une facture
  et l'absence de double déclaration restent à vérifier en sandbox.
- Pour `fr:212`, la documentation décrit notamment les factures d'acompte de
  biens ou de services, même en cas d'option pour les débits, et les services
  sans cette option. Le cas d'une vente ordinaire de bien ne permet pas de
  généraliser à un acompte ; les exceptions et règles fiscales restent à valider.
- Les données rejetées et les reprises possèdent un cycle spécifique documenté
  par la route d'envoi de période. Ne pas automatiser une suppression ni un
  nouvel envoi sans clarification et recette.

La recherche des factures sortantes après résultat inconnu utilise désormais
`has_before` pour la pagination descendante. Elle refuse de conclure si la
pagination est incohérente, dépasse la limite de sécurité ou contient plusieurs
factures portant le même identifiant externe. Les événements de facture sont
lus intégralement, contrôlés puis fusionnés avec les preuves déjà conservées.
Ces garde-fous ont des tests sans réseau ni base ; la concurrence réelle et les
comportements du fournisseur restent à recetter.

La formule BR-CO-16 impose une cohérence entre total TTC, montant déjà payé,
arrondi et montant dû. Le mapping actuel ne fournit ni montant déjà payé ni
arrondi, mais prend le solde courant comme montant dû. Si ce solde a diminué,
le document préparé peut donc être incohérent. La génération est désormais bloquée si le solde courant diffère du total TTC :
c’est un garde-fou, pas le traitement complet des paiements. Le ticket #6 doit
confirmer la chronologie et les acomptes, sans modifier une facture ou preuve
déjà émise.

## Conservation des retours de lots

La synchronisation conserve les événements déjà reçus, même si une réponse
ultérieure ne les contient pas. Les retours identiques sont dédupliqués et deux
versions distinctes d'un même événement restent conservées. Les lots ou
événements incomplets et les incohérences de période ou de pagination arrêtent
la synchronisation au lieu d'effacer une preuve ; les lots enregistrés avant
l'erreur restent conservés. Une transaction et un verrou protègent la mise à
jour de chaque lot existant.

La logique de fusion est couverte par des tests unitaires avec données
fictives. La synchronisation complète, les créations concurrentes et les
verrouillages MariaDB restent à vérifier en recette : ces tests ne prouvent pas
la réception d'un accusé de la plateforme ni de l'administration.
