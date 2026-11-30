<?php

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/redis-deps/vendor/autoload.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__.'/vendor/autoload.php';


use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;
use MongoDB\Database;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

// env configuration
(Dotenv\Dotenv::createImmutable(__DIR__))->load();

function getTwig(): Environment
{
    // twig configuration
    return new Environment(new FilesystemLoader('../templates'));
}

function getMongoDbManager(): Database
{
    $client = new MongoDB\Client("mongodb://{$_ENV['MDB_USER']}:{$_ENV['MDB_PASS']}@{$_ENV['MDB_SRV']}:{$_ENV['MDB_PORT']}");
    return $client->selectDatabase($_ENV['MDB_DB']);
}

function getElasticSearchClient(): Client
{
    return ClientBuilder::create()
        ->setHosts([$_ENV['ELASTIC_HOST']])
        ->build();
}
function getRedisClient(): ?\Predis\Client
{
    if (filter_var($_ENV['REDIS_ENABLE'] ?? 'false', FILTER_VALIDATE_BOOLEAN) === false) {
        return null;
    }

    return new \Predis\Client([
        'scheme' => 'tcp',
        'host'   => $_ENV['REDIS_HOST'],
        'port'   => (int) $_ENV['REDIS_PORT'],
    ]);
}

function getCachedData(?\Predis\Client $redis, string $key, callable $callback, int $ttl = 300)
{
    // Si Redis est désactivé, récupérer directement les données
    if ($redis === null) {
        return $callback();
    }

    // Vérifier si les données existent dans Redis
    $cachedData = $redis->get($key);

    if ($cachedData !== null) {
        // Les données sont présentes dans le cache
        return json_decode($cachedData, true);
    }

    // Sinon, récupérer les données depuis MongoDB
    $data = $callback();

    // Enregistrer les données dans Redis pendant 5 minutes
    $redis->setex($key, $ttl, json_encode($data));

    return $data;
}