<?php

/*include_once '../init.php';

use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

$twig = getTwig();
$manager = getMongoDbManager();

// petite aide : https://github.com/VSG24/mongodb-php-examples

if (!empty($_POST)) {
    // @todo coder l'enregistrement d'un nouveau livre en lisant le contenu de $_POST
} else {
// render template
    try {
        echo $twig->render('create.html.twig');
    } catch (LoaderError|RuntimeError|SyntaxError $e) {
        echo $e->getMessage();
    }*/


require_once __DIR__ . '/../init.php';

use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

$twig = getTwig();
$manager = getMongoDbManager();
$collection = $manager->selectCollection('tp');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Récupération des données du formulaire
    $titre = trim($_POST['titre'] ?? '');
    $auteur = trim($_POST['auteur'] ?? '');
    $edition = trim($_POST['edition'] ?? '');
    $langue = trim($_POST['langue'] ?? '');
    $cote = trim($_POST['cote'] ?? '');
    $siecle = trim($_POST['siecle'] ?? '');

    // Vérification du titre
    if ($titre === '') {
        echo $twig->render('create.html.twig', [
            'error' => 'Le titre est obligatoire.',
            'form' => $_POST
        ]);
        exit;
    }

    // Création du document
    $document = [
        'titre' => $titre,
        'auteur' => $auteur !== '' ? $auteur : null,
        'edition' => $edition,
        'langue' => $langue,
        'cote' => $cote,
        'siecle' => $siecle
    ];

    // Insertion dans MongoDB
    $collection->insertOne($document);

    // Redirection vers la liste des manuscrits
    header('Location: app.php');
    exit;

} else {

    try {
        echo $twig->render('create.html.twig');
    } catch (LoaderError|RuntimeError|SyntaxError $e) {
        echo $e->getMessage();
    }

}

