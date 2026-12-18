<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;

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

function checkDateFormat($date):bool {
    if ( strlen($date) != 10 )
        return false;

    if ( strcmp($date[4], '-') != 0 && strcmp($date[7], '-') != 0)
        return false;

    return true;
}

Flight::route('POST /reserver', function () {
    $message = null;
    $type    = null;

    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData(); 
    $client     = $donnees['client']        ?? '';
    $menu       = $donnees['menu']          ?? '';
    $couverts   = $donnees['couverts']      ?? '';
    $date_debut = $donnees['date_debut']    ?? '';
    $date_fin   = $donnees['date_fin']      ?? '';              
    $date_jour  = $donnees['date_jour']     ?? '';

    $R1 = true;
    $R2 = true;

    // VERIFICATION NOMBRE DE CHARACTERES
    if ( (1 <= strlen($client) && strlen($client) <= 40) == false )
        $R1 = false;

    // VERIFICATION NOMBRE DE COUVERTS
    if ( (1 <= intval($couverts) && intval($couverts) <= 50) == false )
        $R1 = false;

    // VERIFICATION EXISTANCE DU MENU
    $st = $pdo->prepare('SELECT code FROM menus WHERE code = :code');
    $st->execute([':code' => $menu]);
    if ( $st->fetchColumn() == false )
        $R1 = false;

    // VERIFICATION FORMAT DES DATES
    if ( (checkDateFormat($date_debut) && checkDateFormat($date_fin) && checkDateFormat($date_jour)) == false )
        $R2 = false;

    // VERIFICATION DATE DEBUT AVANT DATE FIN
    if ( (intval(substr($date_debut, 8, 2)) < intval(substr($date_fin, 8, 2))) == false )
        $R2 = false;

    // VERIFICATION DUREE INFERIEURE A 5 JOURS
    if ( ( intval(substr($date_fin, 8, 2)) - intval(substr($date_debut, 8, 2)) ) > 5 )
        $R2 = false;

    if ( $R1 == false )
    {
        $message = "R1";
        $type = "erreur";
    }

    if ( $R2 == false )
    {
        $message = "R2";
        $type = "erreur";
    }

    // $st = $pdo->prepare('INSERT INTO reservation(client, menu, couverts, date_debut, montant, status, date_reservation) VALUES(:client, :menu, :couverts, :date_debut, :montant, :status, :date_reservation)');
    // $st->execute([
    //     ':client' => $client,
    //     ':menu' => $menu,
    //     ':couverts' => $couverts,
    //     ':date_debut' => $date_debut,
    //     ':montant' => 0,
    //     ':status' => 'confirmee',
    //     ':date_reservation' => $date_jour
    // ]);

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message,
        'type' => $type,
        'saisie' => [],
        'dateJour' => '2026-03-02',
    ]);
});

Flight::set('flight.debug', true);

Flight::start();