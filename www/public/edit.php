<?php

require_once __DIR__ . '/../init.php';

use MongoDB\BSON\ObjectId;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

$twig = getTwig();
$manager = getMongoDbManager();
$collection = $manager->selectCollection('tp');

$id = $_GET['id'] ?? '';
$entity = null;
$error = null;

if ($id !== '' && preg_match('/^[a-f0-9]{24}$/i', $id)) {
    $entity = $collection->findOne([
        '_id' => new ObjectId($id)
    ]);

    if ($entity === null) {
        $error = 'Manuscrit introuvable.';
    }
} else {
    $error = 'Identifiant invalide ou manquant.';
}

try {
    echo $twig->render('update.html.twig', [
        'entity' => $entity,
        'error' => $error
    ]);
} catch (LoaderError | RuntimeError | SyntaxError $e) {
    echo $e->getMessage();
}
