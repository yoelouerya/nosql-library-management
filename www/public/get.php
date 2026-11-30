<?php

require_once __DIR__ . '/../init.php';

use MongoDB\BSON\ObjectId;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

$twig = getTwig();
$manager = getMongoDbManager();

$entity = null;
$error = null;

// Récupération de l'identifiant depuis l'URL
$id = $_GET['id'] ?? '';

if ($id !== '' && preg_match('/^[a-f0-9]{24}$/i', $id)) {

    // Recherche du manuscrit dans MongoDB
    $collection = $manager->selectCollection('tp');

    $entity = $collection->findOne([
        '_id' => new ObjectId($id)
    ]);

    if ($entity === null) {
        $error = 'Manuscrit introuvable.';
    }

} else {
    $error = 'Identifiant invalide ou manquant.';
}

// Affichage du template Twig
try {
    echo $twig->render('get.html.twig', [
        'entity' => $entity,
        'error' => $error
    ]);
} catch (LoaderError | RuntimeError | SyntaxError $e) {
    echo $e->getMessage();
}
