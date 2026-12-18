<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;

/**
 * Calcul du montant d'une réservation (règles R5, R6 et R7).
 */
final class CalculMontant
{
    public static function calculer(
        int $couverts,
        string $dateDebut,
        string $dateFin,
        string $dateJour,
        int $prixCouvert
    ): int {
        $debut = new DateTimeImmutable($dateDebut);
        $fin = new DateTimeImmutable($dateFin);
        $jour = new DateTimeImmutable($dateJour);

        $nombreJours = (int) $debut->diff($fin)->format('%a') + 1;
        $repas = $couverts * $nombreJours;

        // R5 : prix de base puis majoration express de 10 %.
        $montant = $repas * $prixCouvert;
        $ecart = (int) $jour->diff($debut)->format('%r%a');
        if ($ecart >= 2 && $ecart <= 4) {
            $montant += intdiv($montant * 10, 100);
        }

        // R6 : remise de 10 % pour au moins 100 repas.
        if ($repas >= 100) {
            $montant -= intdiv($montant * 10, 100);
        }

        // R7 : arrondi à la centaine d'Ariary supérieure.
        $reste = $montant % 100;
        if ($reste !== 0) {
            $montant += 100 - $reste;
        }

        return $montant;
    }
}
