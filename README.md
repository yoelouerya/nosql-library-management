# Projet - MongoDB - Redis - ElasticSearch

Objectifs : 

1. Implémenter un crud sur une base MongoDB
2. Accélérer l'application à l'aide de Redis et effectuer un test de charge avec k6 (+InfluxDB et Grafana pour visualiser)
3. Ajouter un moteur de recherche à l'aide d'ElasticSearch (Indexation)
   
Lancement des tests : 
```
docker compose up -d
docker compose run k6 run /scripts/load_test.js
```
Pour plus d'informations voir le rapport (rapport.md)
