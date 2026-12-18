<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use PDO;

/**
 * T3 : règles R3 (délai de préparation) et R4 (disponibilité de la cuisine).
 *
 * Chaque méthode de contrôle renvoie :
 *   - null            si la règle est respectée ;
 *   - un message      (qui commence par le numéro de la règle) si la demande est refusée.
 *
 * Aucune lecture de l'horloge : la date du jour est toujours passée en paramètre.
 */
final class ControleDisponibilite
{
    /** La cuisine sert au plus 120 couverts par jour (R4). */
    public const MAX_COUVERTS_PAR_JOUR = 120;

    /** Le premier jour doit tomber au moins 2 jours après la date du jour (R3). */
    public const DELAI_MINIMUM_JOURS = 2;

    /**
     * R3 : le premier jour tombe au moins 2 jours après la date du jour.
     */
    public static function verifierDelai(string $dateJour, string $dateDebut): ?string
    {
        $jour = self::lireDate($dateJour);
        $debut = self::lireDate($dateDebut);

        if ($jour === null || $debut === null) {
            return 'R3 : impossible de calculer le délai, une des dates est invalide.';
        }

        // %r = signe moins si $debut est avant $jour ; %a = nombre total de jours.
        $ecart = (int) $jour->diff($debut)->format('%r%a');

        if ($ecart < self::DELAI_MINIMUM_JOURS) {
            return 'R3 : le premier jour doit tomber au moins ' . self::DELAI_MINIMUM_JOURS
                . ' jours après la date du jour (écart de ' . $ecart . ' jour(s)).';
        }

        return null;
    }

    /**
     * Somme des couverts des réservations CONFIRMÉES dont la période contient ce jour.
     * Les réservations annulées sont exclues ici, à un seul endroit.
     */
    public static function couvertsReserves(PDO $pdo, string $jour): int
    {
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(couverts), 0)
            FROM reservations
            WHERE statut = 'confirmee'
              AND date_debut <= :jour
              AND date_fin   >= :jour
        ");
        $stmt->execute([':jour' => $jour]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * R4 : pour CHAQUE jour de la période, déjà réservés + demandés <= 120.
     * Un seul jour en dépassement refuse toute la demande.
     */
    public static function verifierDisponibilite(PDO $pdo, int $couverts, string $dateDebut, string $dateFin): ?string
    {
        $jour = self::lireDate($dateDebut);
        $fin = self::lireDate($dateFin);

        if ($jour === null || $fin === null) {
            return 'R4 : impossible de vérifier la disponibilité, une des dates est invalide.';
        }

        while ($jour <= $fin) {
            $texteJour = $jour->format('Y-m-d');
            $deja = self::couvertsReserves($pdo, $texteJour);

            if ($deja + $couverts > self::MAX_COUVERTS_PAR_JOUR) {
                $reste = max(0, self::MAX_COUVERTS_PAR_JOUR - $deja);

                return 'R4 : le ' . $texteJour . ', la cuisine ne peut pas servir ' . $couverts
                    . ' couverts de plus (' . $deja . ' déjà réservés, maximum '
                    . self::MAX_COUVERTS_PAR_JOUR . ' ; il reste ' . $reste . ' place(s)).';
            }

            $jour = $jour->modify('+1 day');
        }

        return null;
    }

    /**
     * Transforme 'AAAA-MM-JJ' en date, ou renvoie null si le texte n'est pas une vraie date.
     * Le '!' met l'heure à 00:00:00 : le calcul d'écart ne dépend donc pas de l'heure actuelle.
     */
    private static function lireDate(string $texte): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $texte);

        if ($date === false || $date->format('Y-m-d') !== $texte) {
            return null;
        }

        return $date;
    }
}