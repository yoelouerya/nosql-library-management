<?php

require_once __DIR__ . '/../init.php';

use MongoDB\BSON\ObjectId;;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

$twig = getTwig();
$manager = getMongoDbManager();
$collection = $manager->selectCollection('tp');

// Paramètres de recherche et de pagination
$search = trim($_GET['q'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$redis = getRedisClient();
$cacheKey = 'tp:manuscrits:liste:es:' . hash('sha256', $search) . ':' . $page;

$result = getCachedData($redis, $cacheKey, function () use (
    $collection, $search, $page, $perPage
) {
    $typeMap = ['root' => 'array', 'document' => 'array', 'array' => 'array'];

    if ($search === '') {
        $total = $collection->countDocuments();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);

        $list = $collection->find([], [
            'sort' => ['titre' => 1, '_id' => 1],
            'skip' => ($page - 1) * $perPage,
            'limit' => $perPage,
            'typeMap' => $typeMap,
        ])->toArray();

        foreach ($list as &$document) {
            $document['_id'] = (string) $document['_id'];
        }
        unset($document);

        return compact('list', 'page', 'totalPages', 'total');
    }

    $client = getElasticSearchClient();
    $page = min($page, 1000);
    $params = [
        'index' => 'manuscrits',
        'body' => [
            'from' => ($page - 1) * $perPage,
            'size' => $perPage,
            'track_total_hits' => true,
            '_source' => false,
            'query' => [
                'multi_match' => [
                    'query' => $search,
                    'fields' => ['titre^3', 'auteur'],
                    'fuzziness' => 'AUTO',
                ],
            ],
        ],
    ];

    $hits = $client->search($params)->asArray()['hits'];
    $total = $hits['total']['value'];
    $totalPages = min(1000, max(1, (int) ceil($total / $perPage)));

    if ($page > $totalPages) {
        $page = $totalPages;
        $params['body']['from'] = ($page - 1) * $perPage;
        $hits = $client->search($params)->asArray()['hits'];
    }

    $list = [];
    $ids = array_column($hits['hits'], '_id');

    if ($ids !== []) {
        $mongoIds = array_map(fn (string $id) => new ObjectId($id), $ids);
        $documents = $collection->find(
            ['_id' => ['$in' => $mongoIds]],
            ['typeMap' => $typeMap]
        );

        $documentsById = [];
        foreach ($documents as $document) {
            $document['_id'] = (string) $document['_id'];
            $documentsById[$document['_id']] = $document;
        }

        foreach ($ids as $id) {
            if (isset($documentsById[$id])) {
                $list[] = $documentsById[$id];
            }
        }
    }

    return compact('list', 'page', 'totalPages', 'total');
}, 60);

$list = $result['list'];
$page = $result['page'];
$totalPages = $result['totalPages'];
$total = $result['total'];
// Affichage du template Twig
try {
    echo $twig->render('index.html.twig', [
        'list' => $list,
        'search' => $search,
        'page' => $page,
        'totalPages' => $totalPages,
        'total' => $total,
    ]);
} catch (LoaderError | RuntimeError | SyntaxError $e) {
    echo $e->getMessage();
}
