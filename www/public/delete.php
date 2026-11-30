<?php

require_once __DIR__ . '/../init.php';

use MongoDB\BSON\ObjectId;

$manager = getMongoDbManager();
$collection = $manager->selectCollection('tp');

// Récupération de l'identifiant depuis l'URL
$id = $_GET['id'] ?? '';

// Vérification de l'identifiant MongoDB
if (!preg_match('/^[a-f0-9]{24}$/i', $id)) {
    http_response_code(400);
    exit('Identifiant invalide.');
}

// Suppression du manuscrit
$result = $collection->deleteOne([
    '_id' => new ObjectId($id)
]);

// Vérification du résultat
if ($result->getDeletedCount() === 0) {
    http_response_code(404);
    exit('Manuscrit introuvable.');
}

// Retour à la liste
header('Location: app.php');
exit;