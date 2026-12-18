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

function checkDateFormat($dateA, $dateB):bool {
    try 
    {
        // VERIFICATION DATE DEBUT ET FIN
        $a = new DateTime($dateA);
        $b = new DateTime($dateB);
        $ecart = (int) $a->diff($b)->format('%r%a');

        // VERIFICATION DUREE INFERIEURE A 5 JOURS ET POSITIF
        if ( $ecart > 5 && $ecart < 0)
            return false;

        // VERIFIE QUE LES DATES EXISTE VRAIMENT
        $d = DateTime::createFromFormat('!Y-m-d', $dateA);
        $valideA = $d !== false && $d->format('Y-m-d') === $dateA;
        $d = DateTime::createFromFormat('!Y-m-d', $dateB);
        $valideB = $d !== false && $d->format('Y-m-d') === $dateB;

        if ( $valideA == false || $valideB == false )
            return false;
    } 
    catch ( Exception $e ) {
        return false;
    }

    return true;
}


function calculerEcart(string $dateA, string $dateB): int {
    $a = new DateTime($dateA);
    $b = new DateTime($dateB);
    return (int) $a->diff($b)->format('%r%a');
}

// FONCTION CALCULER PRIX_BASE
function calculerMontant(PDO $pdo, string $codeMenu, int $nbCouverts, string $date_debut, string $date_fin): float {

    $stmt = $pdo->prepare("SELECT prix FROM menus WHERE code = :code");
    $stmt->execute([':code' => $codeMenu]);
    $prix = $stmt->fetchColumn();
    $totale = $nbCouverts * $prix;

    $ecart = calculerEcart($date_debut, $date_fin);
    if ($ecart >= 2 && $ecart <= 4) {
        $totale = $totale + $totale * 0.10;
    }
    else if ($ecart >= 5) {
        $totale = $totale;
    }

    // PLUS DE 100repas : - 10 % DU MONTANT APRES MAJORATION
    if ($nbCouverts >= 100) {
        $totale = $totale - $totale * 0.10;
    }

    //ARRONDISSEMENT DU MONTANT FINAL
    $totale = intdiv($totale , 100) * 100;   
    return (float) $totale;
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

    // VERIFICATION DES DATES
    if ( checkDateFormat($date_debut, $date_fin) == false )
        $R2 = false;
    
    //VERFICATION QUE LA DATE DE RESERVATION EST ACCEPTE 2JOURS APRES LA RESERVATION SEULEMENT 
    $jour = substr($date_jour,8,2);
    $debut = substr($date_debut,8,2);
    if (intval($jour) + 2 > intval($debut))
        $R3 = false;

    //VERIFICATION QUE COUVERTS RESERVES DOIT ETRE <= 120 
    if ($message == null) {
        $annee_mois = substr($date_debut, 0, 8); 
        $premier    = intval(substr($date_debut, 8, 2));
        $dernier    = intval(substr($date_fin, 8, 2));

        $stmt = $pdo->prepare("SELECT COALESCE(SUM(couverts), 0) FROM reservation WHERE date_debut <= :jour AND date_annulation = NULL");
        $sum = $stmt->execute([":jour" => $date_debut]);
    
        if ( intval($sum) + intval($couverts) > 120 )
            $R4 = false;
    }


    if ( $R1 == false )
    {
        $message += "R1 ";
        $type = "erreur";
    }

    if ( $R2 == false )
    {
        $message += "R2 ";
        $type = "erreur";
    }
    if ( $R3 == false )
    {
        $message += "R3 ";
        $type = "erreur";
    }

    if ( $R4 == false )
    {
        $message += "R4 ";
        $type = "erreur";
    }

   
    if ( $R1 == false || $R2 == false || $R3 == false || $R4 == false )
    {
        $st = $pdo->prepare('INSERT INTO reservation(client, menu, couverts, date_debut, montant, status, date_reservation) VALUES(:client, :menu, :couverts, :date_debut, :montant, :status, :date_reservation)');
        $st->execute([
            ':client' => $client,
            ':menu' => $menu,
            ':couverts' => $couverts,
            ':date_debut' => $date_debut,
            ':montant' => calculerMontant($pdo, $menu, intval($couverts), $date_debut, $date_fin),
            ':status' => 'confirmee',
            ':date_reservation' => $date_jour
        ]);
    }

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message,
        'type' => $type,
        'saisie' => [],
        'dateJour' => '2026-03-02',
    ]);
});

Flight::route('POST /annuler/@id', function (string $id) {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData(); 
    $date_jour = $donnees['date_jour'] ?? '';

    $stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $rs = $stmt->fetch();
    $date_debut = $rs['date_debut'] ?? '';
    $montant = $rs['montant'] ?? '';

    $ecart   = calculerEcart($date_jour, $date_debut);
    $percent = 0;

    if      ( $ecart >= 7 )
        $percent = 100;
    else if ( $ecart >= 3 )
        $percent = 50;
    else if ( $ecart >= 0 )
        $percent = 0;

    $stmt = $pdo->prepare('UPDATE reservations SET statut = :statut, date_annulation = :jour, remboursement = :remboursement WHERE id = :id');
    $stmt->execute([
        ':statut' => 'annulee',
        ':date_annnulation' => $date_jour,
        'remboursement' => invalt($montant) * $percent / 100,
        ':id' => $id
        ]);
    $rs = $stmt->fetch();
});

Flight::set('flight.debug', true);

Flight::start();
