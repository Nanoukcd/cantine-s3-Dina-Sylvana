<?php

declare(strict_types=1);

namespace App;

use DateTime;
use PDO;

/**
 * T2 : règles R1 (saisies) et R2 (dates).
 *
 * Convention : chaque fonction renvoie
 *   - null           si tout est correct ;
 *   - un texte       (« R1 : ... » ou « R2 : ... ») si la règle est violée.
 */
class Validation
{
    // ------------------------------------------------------------
    // R1 : nom, couverts, menu
    // ------------------------------------------------------------
    public static function r1(PDO $pdo, string $client, string $couverts, string $menu): ?string
    {
        // 1) Nom : entre 1 et 40 caractères
        //    (mb_strlen compte « é » comme 1 lettre, strlen compterait 2)
        $longueurNom = mb_strlen($client);
        if ($longueurNom < 1 || $longueurNom > 40) {
            return 'R1 : le nom doit contenir de 1 à 40 caractères.';
        }

        // 2) Couverts : doit être fait uniquement de chiffres ("abc" et "12,5" échouent ici)
        if (!ctype_digit($couverts)) {
            return 'R1 : le nombre de couverts doit être un entier (chiffres uniquement).';
        }

        // 3) Couverts : maintenant que ce sont des chiffres, on peut comparer en nombre
        $nombre = (int) $couverts;
        if ($nombre < 1 || $nombre > 50) {
            return 'R1 : le nombre de couverts doit être compris entre 1 et 50.';
        }

        // 4) Menu : doit exister dans la table menus (requête préparée)
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM menus WHERE code = :code');
        $stmt->execute([':code' => $menu]);
        $nbMenus = (int) $stmt->fetchColumn();
        if ($nbMenus === 0) {
            return "R1 : le menu choisi n'existe pas.";
        }

        // Tout est bon
        return null;
    }

    // ------------------------------------------------------------
    // R2 : dates valides, fin >= début, durée <= 5 jours
    // ------------------------------------------------------------
    public static function r2(string $dateDebut, string $dateFin): ?string
    {
        // 1) Les deux dates doivent exister, au format AAAA-MM-JJ
        if (!self::dateExiste($dateDebut) || !self::dateExiste($dateFin)) {
            return 'R2 : les dates doivent être au format AAAA-MM-JJ et exister vraiment.';
        }

        // On transforme les textes en objets date pour pouvoir les comparer et les soustraire
        $debut = new DateTime($dateDebut);
        $fin   = new DateTime($dateFin);

        // 2) La fin ne doit pas être avant le début
        if ($fin < $debut) {
            return 'R2 : la date de fin ne peut pas être avant la date de début.';
        }

        // 3) Durée : écart en jours + 1 (on compte le premier jour ET le dernier)
        $ecart = (int) $debut->diff($fin)->format('%a');
        $duree = $ecart + 1;
        if ($duree > 5) {
            return "R2 : la durée est de $duree jours, le maximum est 5.";
        }

        return null;
    }

    // ------------------------------------------------------------
    // Outil : « ce texte est-il une vraie date AAAA-MM-JJ ? »
    // ------------------------------------------------------------
    private static function dateExiste(string $texte): bool
    {
        // PHP essaie de lire le texte avec ce format (le « ! » met l'heure à 00:00:00)
        $date = DateTime::createFromFormat('!Y-m-d', $texte);

        // Texte illisible ("10/04/2026", "abc"...)
        if ($date === false) {
            return false;
        }

        // PHP corrige parfois seul : 2026-02-30 devient 2026-03-02.
        // On relit la date en texte : si ce n'est plus le texte d'origine, elle n'existait pas.
        return $date->format('Y-m-d') === $texte;
    }
}