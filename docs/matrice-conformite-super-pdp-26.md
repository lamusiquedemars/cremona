# Matrice de conformité et de recette Super PDP — ticket #26

État documentaire au 2 janvier 2027 ; référence de code : branche
`work/ticket-26-super-pdp`, issue de `999ea527`. Les responsabilités proposées
ci-dessous ne désignent pas des personnes mandatées. Aucun résultat de test
local ne constitue une approbation réglementaire ou fournisseur.

Sources : [DGFiP : présentation et calendrier](https://www.impots.gouv.fr/professionnel/je-decouvre-la-facturation-electronique),
[BOFiP : données de paiement](https://bofip.impots.gouv.fr/bofip/13901-PGP.html/identifiant%3DBOI-TVA-DECLA-20-30-60-20260930),
[spécification Super PDP 1.45.0.beta](https://api.superpdp.tech/openapi/superpdp.json),
[Peppol EN 16931 BR-CO-16](https://docs.peppol.eu/poac/eu/pint-eu/trn-invoice/rule/PINT-EN16931-aligned-rules/).
Le contrat Super PDP lu est une spécification publique ; la recette de la
configuration effective et les engagements contractuels restent à vérifier.

| Exigence / source | Implémentation existante | Test ou preuve disponible | Écart / prochaine vérification | Responsable proposé |
| --- | --- | --- | --- | --- |
| Réception des factures assujettis / DGFiP | Relecture complète paginée, reprise des originaux manquants et événements, originaux privés | Tests simulés de reprise et pagination ; lecture sandbox réussie mais liste vide ; synchronisation avec base et réception non recettées | Tester réellement reprise, concurrence, formats et isolation ; la relecture complète coûte davantage et s’arrête explicitement au-delà de 100 pages | Intégration, fournisseur |
| B2B France, facture / DGFiP | Génération CII et transmission Super PDP avec validation et suivi | Facture fictive générée, validée et déposée en sandbox ; événement `api:uploaded` lu ; pas de recette de bout en bout | Vérifier statut fiscal, identité et SIREN, rattachement PA, rejet et accusés ; classification actuelle provisoire | Produit, intégration |
| B2B France, paiement / BOFiP | Les nouveaux règlements préparent un brouillon local « à compléter » | Tests de classification sans base ; aucune émission | Déterminer si la TVA est exigible à l'encaissement, les exceptions et le flux adapté ; aucun envoi automatique | Fiscaliste, fournisseur, intégration |
| B2C bien ordinaire / DGFiP et BOFiP | Brouillon transaction et paiement non transmis ; qualification déclarative | Code et tests de garde-fous | La vente d'un bien payé ne suffit pas à justifier un e-reporting de paiement ; déterminer l'obligation de transaction et les exceptions | Fiscaliste, produit |
| B2C service / BOFiP | Brouillons et saisie déclarative de l'exigibilité | Tests unitaires locaux ; pas de déclaration sandbox | Vérifier option pour les débits, franchise, autoliquidation, dates, TVA et encaissements partiels | Fiscaliste, fournisseur |
| International / DGFiP et OpenAPI | Brouillon non transmissible et contrôles élémentaires d'identifiant | Tests unitaires avec données fictives | Vérifier territoire, statut, schémas complets, traitement en devise et livraison de données/retours | Fiscaliste, intégration |
| Nature mixte et TVA multiples / OpenAPI sous-totaux | Saisie déclarative « mixte » ; brouillon de paiement sans ventilation inventée | Tests unitaires : aucun taux moyen n'est proposé | Définir la ventilation justifiée par taux, traitement des arrondis et justificatifs ; ne pas soumettre le brouillon | Fiscaliste, fournisseur |
| Acomptes et remboursements / BOFiP, OpenAPI `fr:212` | Avoir lié à une facture dans le modèle | Référence d'origine vérifiée par test unitaire | Qualifier les types d'acompte, TVA sur biens et services, remboursement négatif et dates ; recette dédiée avec #6 | Fiscaliste, fournisseur |
| Avoirs et rectifications / EN 16931 | Référence de facture d'origine dans le CII | Test unitaire de référence | Vérifier liens, montants, formats, règles d'annulation et accusés en sandbox | Produit, intégration, fiscaliste |
| Montants PDF/CII / #6, EN 16931 BR-CO-16 | Génération bloquée si le solde courant diffère du total TTC ; PDF affiche le total TTC | Tests sans base sur factures fictives ; lecture seule d’une facture réelle payée : son solde diffère de son total, ce qui rendrait le mapping sans BT-113 incohérent avec BR-CO-16 | Mesure conservatoire : elle bloque aussi les cas légitimes sans résoudre acomptes ou chronologie. Définir les montants à l’émission sous #6, sans altérer des preuves émises | Intégration, fiscaliste |
| Reprise après réponse incertaine / OpenAPI | Blocage `submission_unknown` et recherche d'identifiant externe utilisant `has_before` en ordre descendant | Tests sans base sur pagination, réponse incomplète et doublons ; deux pages HTTP simulées | Vérifier les garanties applicables aux factures, la limite de recherche et les reprises réelles ; la recherche incomplète reste bloquante | Intégration, fournisseur |
| Statuts et accusés / OpenAPI | Lecture paginée des événements, conservation des retours de lots ; événement entrant inchangé ou refusé si sa version distante diffère | Tests unitaires et HTTP simulé ; aucun accusé réel | Tester concurrence et rattachement pièce/lot/accusé ; concevoir la conservation de plusieurs versions d’un même événement entrant, actuellement signalée et bloquante | Intégration |
| Dédoublonnage e-reporting / OpenAPI | Aucune route de création de données e-reporting activée | La spécification décrit `external_id` pour les quatre catégories ; un doublon est omis de la réponse | Confirmer alimentation automatique depuis facture, rapprochement, recherche et risque de double flux avant toute implémentation d'envoi | Fournisseur, intégration |
| Périodes et régime TVA / DGFiP, OpenAPI | Aperçu demandé par date, nature et rôle | En sandbox : aperçu transaction XML reçu en `text/plain`, paiement `204` ; tests HTTP simulés | Vérifier régime effectif, périodicité et périodes partielles ; l'aperçu n'est pas une preuve d'envoi | Fiscaliste, fournisseur |
| Conservation et réversibilité / contrat à confirmer | Original reçu privé, historique d'aperçus et événements | Tests sans base sur fusion d'événements ; pas de recette complète | Tester intégrité, export exhaustif, restauration, durées et suppression autorisée ; clarifier les engagements fournisseur | Produit, fournisseur |
| Cloisonnement organisations et droits / exigences produit | Contexte organisation, permissions du module et historique déclaratif | Tests existants écrits avec SQLite en mémoire ; non réexécutés sur ce poste dans ce lot | Recetter sur environnement de test autorisé, y compris secrets, originaux, événements et utilisateurs en lecture seule | Intégration |
| Identification sandbox / OpenAPI `companies/me` | Vérification de `env=sandbox` et de l’identifiant de société avant chaque opération du client de test | Compte local confirmé sandbox par l’API ; tests HTTP simulés bloquant les environnements production ou inconnus | Maintenir le contrôle avant chaque opération ; confirmer avec le fournisseur les garanties et limites de l’isolement sandbox | Fournisseur, intégration |

## Critères de passage à la recette

1. Valider les règles par type d'opération et le contrat fournisseur, notamment
   les cas mixtes, acomptes, franchises et débits.
2. Identifier et vérifier un compte **sandbox** et une méthode de test autorisés ; utiliser
   uniquement des données fictives, sans copier de données ni de secrets de
   production. La création d'une transaction ou d'un paiement est une action
   de transmission programmée, pas un aperçu.
3. Vérifier les formats, doublons, réponse perdue, concurrence, rejets,
   corrections, archivage, isolement, rattachement et preuves anonymisées.
4. Réconcilier la branche avec la référence d'intégration et traiter séparément
   toute migration. Aucune compatibilité officielle n'est revendiquée avant les
   vérifications exigées et les validations pertinentes.
