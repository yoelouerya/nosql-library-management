<?php

require_once __DIR__ . '/../init.php';

use MongoDB\BSON\ObjectId;

$manager = getMongoDbManager();
$collection = $manager->selectCollection('tp');

$id = $_POST['id'] ?? '';
$titre = trim($_POST['titre'] ?? '');

if (
    !preg_match('/^[a-f0-9]{24}$/i', $id) ||
    $titre === ''
) {
    http_response_code(400);
    exit('Identifiant invalide ou titre obligatoire.');
}

$result = $collection->updateOne(
    ['_id' => new ObjectId($id)],
    [
        '$set' => [
            'titre' => $titre,
            'auteur' => trim($_POST['auteur'] ?? '') ?: null,
            'siecle' => trim($_POST['siecle'] ?? ''),
            'cote' => trim($_POST['cote'] ?? ''),
            'langue' => trim($_POST['langue'] ?? ''),
            'edition' => trim($_POST['edition'] ?? '')
        ]
    ]
);

if ($result->getMatchedCount() === 0) {
    http_response_code(404);
    exit('Manuscrit introuvable.');
}

header('Location: app.php');
exit;