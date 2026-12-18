<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;
use App\Validation;
use App\ControleDisponibilite;
use App\CalculMontant;

Flight::set('flight.views.path', __DIR__ . '/../views');

// Page d'accueil : formulaire de réservation et liste des réservations.
Flight::route('GET /', function () {
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => null,        // texte affiché en haut de page
        'type' => 'succes',       // 'succes' ou 'erreur'
        'saisie' => [],           // valeurs à remettre dans le formulaire
        'dateJour' => '2026-03-02',
    ]);
});

Flight::route('POST /reserver', function () {
       // 1. Lecture du formulaire
    $donnees = Flight::request()->data->getData();

    $client     = trim((string) ($donnees['client']     ?? ''));
    $menu       = (string) ($donnees['menu']       ?? '');
    $couverts   = (string) ($donnees['couverts']   ?? '');
    $dateDebut  = (string) ($donnees['date_debut'] ?? '');
    $dateFin    = (string) ($donnees['date_fin']   ?? '');
    $dateJour   = (string) ($donnees['date_jour']  ?? '2026-03-02');

    $pdo = Database::connexion();

    // 2. Valeurs à renvoyer au formulaire (pour réaffichage)
    $saisie = [
        'client'      => $client,
        'menu'        => $menu,
        'couverts'    => $couverts,
        'date_debut'  => $dateDebut,
        'date_fin'    => $dateFin,
        'date_jour'   => $dateJour,
    ];

    // 3. Paramètres communs à la vue (liste + menus + saisie + dateJour)
    $baseParams = [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus'        => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'saisie'       => $saisie,
        'dateJour'     => $dateJour,
    ];

        // 3b. Contrôles des règles (ordre fixe : le premier refus s'affiche seul)
    $erreur = null;
    $erreur ??= Validation::r1($pdo, $client, $couverts, $menu);
    $erreur ??= Validation::r2($dateDebut, $dateFin);
    
    // T3 : R3 (délai) puis R4 (disponibilité). Le premier refus s'affiche seul.
    $erreur = ControleDisponibilite::verifierDelai($dateJour, $dateDebut)
        ?? ControleDisponibilite::verifierDisponibilite($pdo, (int) $couverts, $dateDebut, $dateFin);

    if ($erreur !== null) {
        Flight::render('accueil', array_merge($baseParams, [
            'message' => $erreur,
            'type'    => 'erreur',
        ]));
        return; // on sort : l'INSERT en dessous n'est jamais atteint
    }

    // 4. Calcul du montant (T5 : R5, R6 et R7)
    $stmtPrix = $pdo->prepare('SELECT prix FROM menus WHERE code = :code');
    $stmtPrix->execute([':code' => $menu]);
    $prixCouvert = (int) $stmtPrix->fetchColumn();
    $montant = CalculMontant::calculer($couverts === '' ? 0 : (int) $couverts, $dateDebut, $dateFin, $dateJour, $prixCouvert);

    // 5. Enregistrement
    $stmt = $pdo->prepare('
        INSERT INTO reservations (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation)
        VALUES (:client, :menu, :couverts, :date_debut, :date_fin, :montant, :statut, :date_reservation)
    ');
    $stmt->execute([
        ':client'           => $client,
        ':menu'             => $menu,
        ':couverts'         => $couverts,
        ':date_debut'       => $dateDebut,
        ':date_fin'         => $dateFin,
        ':montant'          => $montant,
        ':statut'           => 'confirmee',
        ':date_reservation' => $dateJour,
    ]);

    // 6. Réaffichage avec message de succès
    Flight::render('accueil', array_merge($baseParams, [
        'message' => 'Réservation enregistrée pour ' . htmlspecialchars($client, ENT_QUOTES, 'UTF-8')
            . '. Montant : ' . number_format($montant, 0, '', ' ') . ' Ar.',
        'type'    => 'succes',
    ]));
});



// Vos routes sont à ajouter ici, avant Flight::start() (voir ENONCE.md).

Flight::start();
