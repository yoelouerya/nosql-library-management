<?php

require_once __DIR__ . '/../init.php';

$client = getElasticSearchClient();
$collection = getMongoDbManager()->selectCollection('tp');
$index = 'manuscrits';

if (!$client->indices()->exists(['index' => $index])->asBool()) {
    $client->indices()->create([
        'index' => $index,
        'body' => [
            'mappings' => [
                'properties' => [
                    'titre' => ['type' => 'text', 'analyzer' => 'french'],
                    'auteur' => ['type' => 'text', 'analyzer' => 'french'],
                ],
            ],
        ],
    ]);
}

$nombre = 0;

foreach ($collection->find([], ['projection' => ['titre' => 1, 'auteur' => 1]]) as $manuscrit) {
    $client->index([
        'index' => $index,
        'id' => (string) $manuscrit['_id'],
        'body' => [
            'titre' => $manuscrit['titre'] ?? null,
            'auteur' => $manuscrit['auteur'] ?? null,
        ],
    ]);

    $nombre++;
}

$client->indices()->refresh(['index' => $index]);
echo "$nombre manuscrit(s) indexé(s).\n";