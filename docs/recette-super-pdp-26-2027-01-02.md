# Recette Super PDP — ticket #26 — 2 janvier 2027

La société interrogée par `GET /v1.beta/companies/me` a confirmé
`env=sandbox`. Les identifiants et données de production n’ont pas été copiés.
La spécification publique consultée est la version `1.45.0.beta`.

- Deux factures entièrement fictives, B2B et B2C, ont été générées par le
  service sandbox, validées au format CII, puis déposées dans cette sandbox.
  Pour chacune, la lecture des événements a retourné `api:uploaded`. Aucun
  identifiant de corrélation n’a été conservé pendant cette manipulation :
  ce constat ne permet donc pas une vérification ultérieure par pièce.
- L’aperçu des transactions demandé pour le 2 janvier était un XML bien
  formé, servi avec `Content-Type: text/plain` ; l’aperçu des paiements a
  répondu `204`, sans contenu. Ces aperçus portent sur une période et ne
  prouvent pas qu’ils contiennent les factures fictives déposées.
- Le client sandbox vérifie désormais l’environnement auprès de l’API avant
  toute opération. Les tests simulés vérifient le blocage si l’environnement
  est production ou inconnu. L’aperçu accepte le type observé uniquement si
  son contenu est un XML bien formé sans déclaration DOCTYPE.

Aucun accusé fiscal, réception par un destinataire ou rapprochement de bout
en bout n’a été établi. La qualification des opérations, le contrôle des
doublons et la conservation de preuves corrélées restent à recetter. Aucun
envoi de facture réelle ni modification de production n’a été effectué.

## Factures reçues et montants

La lecture complète de la liste des factures reçues a été exécutée en lecture
seule après confirmation de `env=sandbox` : elle a réussi et la liste était
vide. Aucun téléchargement d’original ni événement entrant réel n’a donc pu
être vérifié. Les tests simulés couvrent reprise depuis le début, pagination
incomplète et limites ; ils ne remplacent pas une recette avec base de données.

Sur des modèles fictifs en mémoire, une facture impayée conserve un montant
dû égal au total TTC. La génération est refusée si son solde courant diffère
du total, y compris après paiement partiel ou total. Ce blocage conservatoire
n’établit pas le traitement fiscal des acomptes et peut empêcher des opérations
légitimes jusqu’à la correction du ticket #6.

## Confrontation en lecture seule à la facture Atelier

La facture existante de l’organisation Atelier Ivo Incidit est émise et payée.
Son solde courant diffère du total TTC : le mapping qui utilisait ce solde sans
montant déjà payé produirait une incohérence avec BR-CO-16. Il s’agit d’un
contrôle des données et du mapping, pas d’une régénération ou d’une validation
du document réel. Aucun montant ni détail du client n’est reproduit ici.

La base locale actuellement configurée pour Cremona contient Contempo et ne
contient pas l’organisation Atelier. Une reprise visible dans l’application
doit préserver cette base et ses documents, tenir compte des identifiants et
dépendances, et exclure les identifiants d’intégration de production. Aucune
copie n’a été effectuée pendant cet inventaire en lecture seule.
