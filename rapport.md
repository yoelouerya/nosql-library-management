# Catalogue de manuscrits de Clermont Auvergne Métropole

**Rapport des trois travaux pratiques de Big Data · ISIMA**

**Nom** — Youness EL OUERYAGHELY  
**Enseignant** — Lionel ANTRAIGUE


## Introduction

Comment permettre à un lecteur de retrouver un manuscrit dont il ne connaît qu’un mot du titre ou le nom de l’auteur, tout en donnant au gestionnaire les moyens de corriger la notice ? Les trois TP répondent à cette question sur un même catalogue. Le premier construit l’application de gestion autour de MongoDB. Le deuxième mesure l’intérêt d’un cache Redis sur les pages fréquemment consultées. Le troisième ajoute un index Elasticsearch pour rechercher les titres et les auteurs, y compris lorsque la saisie comporte une faute.

L’application utilise PHP pour traiter les requêtes et Twig pour produire les pages HTML. Docker Compose relie les services. MongoDB conserve la notice complète, Redis mémorise temporairement une page de résultats et Elasticsearch conserve les champs nécessaires à la recherche. L’identifiant MongoDB relie chaque résultat de recherche à la fiche affichée.

### Organisation du projet

Le navigateur accède à l’application par le port `8080` de la machine. Docker transmet la requête au port `80` de `tpmongo-php`. Le dossier local `www/` est monté dans ce conteneur à l’emplacement `/var/www/app` : les pages ouvertes dans PhpStorm et les scripts exécutés depuis le terminal PHP utilisent donc les mêmes fichiers. Le point d’entrée de la liste est `www/public/app.php`. Les fonctions de connexion sont regroupées dans `www/init.php` et le rendu HTML dans `www/templates/`.

Cette distinction entre machine hôte et conteneur intervient à plusieurs reprises. Le navigateur ouvre Kibana sur `localhost:5601`, alors que le client PHP joint Elasticsearch sur le réseau Docker par le nom `tpmongo-elasticsearch`. Depuis PHP, `localhost` désigne le conteneur PHP lui-même.

## TP 1 — Administrer les manuscrits avec MongoDB

### Du fichier ouvert à la notice consultable

Le jeu de données est le catalogue des manuscrits de la bibliothèque du patrimoine de Clermont Auvergne Métropole. L’import du tableau JSON avec `mongoimport --jsonArray` alimente la collection `tp`. Chaque document conserve les informations disponibles sur un manuscrit, notamment son titre, son auteur, sa cote, son siècle, sa langue et son édition. Le modèle documentaire permet de garder une notice même si l’auteur est inconnu. Dans l’application, le titre est obligatoire à la saisie et plusieurs autres champs restent facultatifs. [Catalogue source](https://opendata.clermontmetropole.eu/explore/dataset/catalogue-manuscrits-bibliotheque-patrimoine/information/)

La requête suivante permet de vérifier l’import dans la console MongoDB et de lire une notice sans afficher tous ses champs.

```javascript
use tp
db.tp.findOne({}, { titre: 1, auteur: 1, cote: 1 })
```

### Créer, lire, modifier et supprimer

L’application traite l’identifiant transmis dans l’URL sous forme de chaîne. Pour ouvrir une fiche, `get.php` vérifie qu’il contient 24 caractères hexadécimaux, le convertit en `ObjectId`, puis interroge la collection. Cette conversion permet de cibler la bonne notice même si plusieurs manuscrits portent le même titre.

| Action du gestionnaire | Fichiers dans `www/public/` | Opération MongoDB |
|---|---|---|
| Créer une notice | `create.php` | `insertOne` après vérification du titre |
| Ouvrir une fiche | `get.php` | `findOne` sur le champ `_id` |
| Corriger une notice | `edit.php`, puis `update.php` | Lecture de la fiche, puis `updateOne` avec `$set` |
| Supprimer une notice | `delete.php` | `deleteOne` sur le champ `_id` |

Le catalogue affiche dix notices par page. Dans la version du TP 1, PHP compte les documents correspondant au filtre, puis applique un tri par titre et par identifiant avant la pagination. Le formulaire transmet la recherche dans le paramètre GET `q`. Une expression régulière insensible à la casse cherche la chaîne dans plusieurs champs, dont le titre, l’auteur et la cote. Cette première version retrouve une chaîne présente dans une notice, mais une lettre manquante peut suffire à faire disparaître le résultat.

**Exemple de mise à jour.** Lorsqu’un gestionnaire corrige la cote, `edit.php` charge d’abord les valeurs de la notice dans le formulaire. À la validation, `update.php` contrôle l’identifiant et le titre, puis transmet les champs modifiables à `$set`. Les autres propriétés issues de l’import restent présentes. Le code distingue deux cas d’erreur : une saisie invalide reçoit le statut HTTP 400, tandis qu’un identifiant de forme valide qui ne correspond à aucune notice reçoit le statut 404. Après une mise à jour réussie, le navigateur est redirigé vers la liste.

**Exemple de pagination.** Pour une demande portant sur la deuxième page, avec dix résultats par page, le décalage vaut `(2 - 1) × 10 = 10`. MongoDB saute donc les dix premières notices du tri et renvoie les dix suivantes. Le tri secondaire sur `_id` départage les titres identiques. Le comptage utilise le même filtre que la lecture, de sorte que le nombre de pages affiché par Twig corresponde à la recherche en cours.

> **1 — Exemple du code CRUD.**

![Modification d’un manuscrit dans update.php](captures/CRUD.png)

> **2 — Résultat dans l’application.**
![localhost](captures/8080.png)
> 
## TP 2 — Mesurer l’effet d’un cache Redis

### Choix des données à mettre en cache

Deux lecteurs qui ouvrent la première page demandent le même comptage et les mêmes dix notices. La fonction `getCachedData()`, définie dans `www/init.php`, évite de répéter ces opérations pour chaque visite. Lorsque `REDIS_ENABLE` est activé, PHP construit une clé à partir du texte recherché et du numéro de page. Un appel à `GET` récupère le résultat s’il existe. À défaut, PHP interroge MongoDB puis enregistre avec `SETEX` la liste et ses métadonnées de pagination, sérialisées en JSON.

Pour la liste, la durée de vie passée à la fonction est de **60 secondes**. Deux recherches différentes ou deux pages successives disposent ainsi de clés distinctes. En contrepartie, après une modification de notice, une page déjà en cache peut encore présenter son ancien contenu jusqu’à l’expiration de sa clé.

> **3 — Code du cache.** ![catch](captures/catch.png)
> **4 — Etat du cache.**
> ![redis](captures/redis_m.png)

### Exemple de lecture avec et sans cache

Prenons deux visites successives de `app.php?page=2`. Avec le cache désactivé, chacune déclenche un comptage et une lecture dans MongoDB. Avec le cache activé et une clé encore absente, la première visite effectue ces mêmes opérations, puis enregistre en une seule valeur les dix notices, le numéro de page, le nombre total de résultats et le nombre de pages. Lors de la seconde visite, PHP décode cette valeur et la transmet à Twig. Le lecteur obtient ainsi la liste et le total calculés au même instant.

Dans le code du TP 2, la clé commence par `tp:manuscrits:liste:`, suivie de l’empreinte SHA-256 du texte recherché et du numéro de page. Une visite de la page 1 ne peut donc pas remplir la clé de la page 2. Le délai de 60 secondes s’applique à partir de l’écriture de la clé. Pour observer le mécanisme, on peut ouvrir la même page deux fois, relever sa clé dans Redis Commander et vérifier avec `TTL <clé>` que le temps restant continue de décroître lors de la deuxième lecture.

### Protocole et résultats k6

Les deux essais du TP 2 utilisent le même script, `k6/load_test.js`, avec **5 utilisateurs virtuels pendant 30 secondes**. Chaque utilisateur ouvre la liste, sa deuxième page, puis une fiche. Une itération sur cinq, il crée une notice de test, la recherche et la supprime. Une pause d’une seconde sépare les itérations. La métrique personnalisée `liste_duree` mesure spécifiquement les deux pages de liste. La métrique `http_req_duration` couvre toutes les requêtes HTTP du scénario. Les mesures sont envoyées à InfluxDB pour leur consultation dans Grafana.

| Indicateur k6 | Sans cache | Avec cache |
|---|---:|---:|
| Durée moyenne des pages de liste | 14,36 ms | 12,68 ms |
| Durée médiane des pages de liste | 12,18 ms | 9,50 ms |
| 95e percentile des pages de liste | 32,24 ms | 27,85 ms |
| Durée moyenne, toutes requêtes HTTP | 15,88 ms | 14,81 ms |
| 95e percentile, toutes requêtes HTTP | 66,53 ms | 94,94 ms |
| Requêtes HTTP / itérations terminées | 525 / 145 | 525 / 145 |
| Vérifications réussies / total | 670 / 670 | 670 / 670 |
| Requêtes HTTP en échec | 0 | 0 |

Journaux complets du projet : [essai sans cache](test_no_cache.txt) et [essai avec cache](test_with_cache.txt).

Sur les pages mises en cache, le temps moyen diminue de **1,68 ms**, soit **11,7 %**. La baisse se retrouve au 95e percentile, de 32,24 à 27,85 ms. À l’échelle du parcours complet, la moyenne diminue aussi, mais le 95e percentile augmente de 66,53 à 94,94 ms. Le gain observé concerne donc surtout les lectures répétées de la liste. Le résumé global regroupe aussi les lectures de fiches et les écritures. Avec un seul essai par configuration, il ne permet pas d’attribuer la hausse des requêtes les plus lentes à une opération précise.

**Lecture des mesures.** Un 95e percentile de 27,85 ms signifie qu’environ 95 % des requêtes de liste de l’essai avec cache se terminent dans ce délai. La médiane descend de 12,18 à 9,50 ms, ce qui montre que l’écart concerne également une visite ordinaire. Le débit global évolue peu, de 17,09 à 17,16 requêtes par seconde. Avec cinq utilisateurs et une pause d’une seconde entre deux parcours, un gain de quelques millisecondes sur une page pèse peu sur le nombre d’itérations terminées.

Les 670 vérifications apportent une information complémentaire aux durées. Par exemple, le scénario contrôle la redirection après création, recherche le titre de test dans la page reçue et en extrait un identifiant avant d’appeler la suppression. Les deux journaux correspondent au scénario du TP Redis, à l’époque où la recherche consultait directement MongoDB. Rejouer le même parcours sur le TP 3 suppose que la notice nouvellement créée soit aussi indexée avant sa recherche.

> **5 — Scénario k6.** 
> ![ks](captures/k6.png)

## TP 3 — Rechercher par titre ou par auteur avec Elasticsearch

### Connexion et indexation

Depuis le conteneur PHP, le client utilise l’adresse `http://tpmongo-elasticsearch:9200` définie par `ELASTIC_HOST` dans `www/.env`. La fonction `getElasticSearchClient()` construit le client avec cette adresse. L’appel à `info()` depuis PHP a renvoyé **8.12.2**.

Le script `www/command/indexation.php` parcourt la collection MongoDB et envoie le titre et l’auteur de chaque notice dans l’index `manuscrits`. Il réutilise la représentation textuelle du `_id` MongoDB comme identifiant Elasticsearch. Une nouvelle exécution peut ainsi mettre à jour une notice existante sans la dupliquer. La vérification dans Kibana avec `GET manuscrits/_count` a renvoyé **2 818 documents**, avec un shard interrogé et aucune défaillance.

> **6 — Code d’indexation.**
> ![index](captures/indexation.PNG)

> **7 — Index obtenu.** 
> ![kibana](captures/kibana.ONG)

### Expérience dans Kibana : observer le rôle du champ et du score

L’index d’exercice `tp3_demo_manuscrits` permet d’isoler deux cas. Dans le premier document, « d’Auvergne » figure dans le titre *Chronique des ducs d’Auvergne*. Dans le second, l’expression apparaît dans le nom de l’auteur, *Pierre d’Auvergne*. Une recherche limitée à `titre` ne peut sélectionner le second document sur la seule présence de ce nom. Avec deux clauses `match` réunies dans `bool.should` et `minimum_should_match` fixé à 1, une correspondance dans l’un des deux champs suffit.

La comparaison consiste ensuite à conserver les mêmes documents et le même terme, puis à déplacer le poids de 3 du titre vers l’auteur. Dans la réponse Kibana, `hits.total.value` permet de comparer le nombre de résultats et `hits.hits` de lire, pour chacun, son identifiant et son `_score`. On peut ainsi distinguer les deux questions posées au moteur : quelles notices correspondent et dans quel ordre doivent-elles être présentées ?

### Du mot saisi à la fiche affichée

Le formulaire du catalogue transmet toujours le terme recherché dans `q`. Lorsqu’une page de résultats est absente du cache, `app.php` envoie une requête `multi_match` sur `titre^3` et `auteur`. Une correspondance dans le titre reçoit un poids plus élevé dans le calcul du score. Le paramètre `fuzziness: AUTO` autorise un nombre d’écarts adapté à la longueur du terme. L’analyseur `french` traite les élisions et rapproche des formes fléchies telles qu’un singulier et son pluriel.

Pour chaque page, Elasticsearch renvoie les identifiants classés par pertinence. PHP les convertit en `ObjectId` et récupère les notices dans MongoDB avec `$in`. Une dernière étape est nécessaire : cette lecture MongoDB ne garantit pas l’ordre du score. PHP réordonne donc les notices selon la liste d’identifiants fournie par Elasticsearch avant le rendu Twig. Quand le champ de recherche est vide, le catalogue conserve son tri alphabétique.

La requête ci-dessous reproduit dans Kibana le principe de la recherche applicative. Le mot « chronique » sert d’exemple de saisie. Le paramètre `_source` rend ici le titre et l’auteur visibles pour examiner les résultats, alors que PHP demande uniquement les identifiants avant de consulter MongoDB.

```http
GET manuscrits/_search
{
  "size": 10,
  "_source": ["titre", "auteur"],
  "query": {
    "multi_match": {
      "query": "chronique",
      "fields": ["titre^3", "auteur"],
      "fuzziness": "AUTO"
    }
  }
}
```

Pour interpréter les essais, il faut distinguer la variation grammaticale de la faute de saisie. Avec « chronique » et « chroniques », l’analyseur français peut ramener les deux formes au même terme. La requête `_analyze` sur le champ `titre` permet de comparer ces termes directement. Avec une lettre oubliée au milieu d’un mot, la recherche approximative peut encore trouver un terme indexé proche. Le `boost` intervient ensuite dans le classement. Une pondération de 3 sur le titre augmente la contribution de ce champ sans imposer à elle seule un ordre fixe à tous les résultats.

> **8 — Code de la recherche.**
> ![k](captures/fuz.PNG)

### Deux difficultés rencontrées

**Démarrage d’Apache.** Au lancement de l’application, le port 8080 ne répondait pas et le processus PHP quittait le conteneur. Le journal Apache signalait l’erreur `AH02291` sur `/var/www/app/var/log/`. Le répertoire `www` du projet étant monté dans `/var/www/app`, la correction a consisté à créer `www/var/log` sur la machine hôte, puis à relancer le service `tpmongo-php`.

**Élision dans « d’Auvergne ».** Dans l’index de démonstration, rechercher « auvergne » dans le titre « Chronique des ducs d’Auvergne » a d’abord renvoyé zéro résultat. La requête `_analyze` permet d’examiner les termes produits pour le champ. Ce cas illustre le choix de l’analyseur français dans l’index final : l’élision doit être traitée lors de l’analyse du texte pour qu’un lecteur puisse saisir simplement « Auvergne ».

## Conclusion

Ces TP montrent trois façons complémentaires de représenter une même notice. MongoDB porte les données modifiables du catalogue. Redis conserve, pendant une minute, une réponse déjà calculée. Elasticsearch organise les titres et les auteurs pour retrouver puis classer les manuscrits. Leur articulation repose sur deux choix concrets : une clé de cache qui distingue recherche et page, et un identifiant partagé qui permet de revenir du résultat de recherche à la notice complète.

Les mesures k6 montrent pourquoi il faut observer la page dont on cherche à améliorer la performance : le gain de 11,7 % sur la durée moyenne des listes coexiste avec une hausse du 95e percentile global. Le travail sur Elasticsearch met en évidence une autre contrainte, celle de la fraîcheur des données. L’indexation par script reflète l’état de MongoDB au moment de son exécution. Une notice créée ou corrigée doit être indexée pour que sa nouvelle version soit recherchable, et une suppression dans MongoDB demande aussi une suppression dans l’index. Ce sont les opérations à synchroniser si le catalogue doit ensuite évoluer en continu.
