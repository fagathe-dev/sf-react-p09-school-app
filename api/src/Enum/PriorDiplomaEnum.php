<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Diplôme comptable déjà obtenu par l'apprenant (déclaré à l'accueil, modifiable dans le profil), ouvrant droit
 * aux dispenses officielles (arrêté du 22 mai 2020) : le parcours BTS CG est acquis et les UE dispensées du DCG
 * sont pré-cochées. Un parcours acquis ou une UE dispensée reste lisible en révision (aucun chapitre verrouillé),
 * sans compter dans la progression, le prérequis du diplôme suivant ni le planning.
 */
enum PriorDiplomaEnum: string
{
    case None = 'none';
    case BtsCg = 'bts_cg';
    case BtsCgo = 'bts_cgo';
    case Dcg = 'dcg';

    public function getLabel(): string
    {
        return match ($this) {
            self::None => 'Aucun diplôme comptable',
            self::BtsCg => 'BTS CG (Comptabilité et Gestion)',
            self::BtsCgo => 'BTS CGO (Comptabilité et Gestion des Organisations, jusqu\'en 2016)',
            self::Dcg => 'DCG (Diplôme de Comptabilité et de Gestion)',
        };
    }

    public function getShortLabel(): string
    {
        return match ($this) {
            self::None => '',
            self::BtsCg => 'BTS CG',
            self::BtsCgo => 'BTS CGO',
            self::Dcg => 'DCG',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::None => 'Cursus complet : BTS CG, puis DCG, puis DSCG.',
            self::BtsCg => 'BTS CG acquis (DCG ouvert) et dispense des UE 1, 5, 8, 9 et 13 du DCG.',
            self::BtsCgo => 'BTS CG acquis (DCG ouvert) et dispense des UE 1, 5, 6, 8, 9 et 13 du DCG.',
            self::Dcg => 'BTS CG et DCG acquis : le DSCG est ouvert.',
        };
    }

    /** @return list<string> parcours (diplômes) acquis */
    public function acquiredTrackSlugs(): array
    {
        return match ($this) {
            self::None => [],
            self::BtsCg, self::BtsCgo => ['btscg'],
            self::Dcg => ['btscg', 'dcg'],
        };
    }

    /** @return list<string> UE officiellement dispensées (pré-cochées, ajustables par l'apprenant) */
    public function exemptedUnitSlugs(): array
    {
        return match ($this) {
            self::None, self::Dcg => [],
            self::BtsCg => ['dcg-ue01', 'dcg-ue05', 'dcg-ue08', 'dcg-ue09', 'dcg-ue13'],
            self::BtsCgo => ['dcg-ue01', 'dcg-ue05', 'dcg-ue06', 'dcg-ue08', 'dcg-ue09', 'dcg-ue13'],
        };
    }
}
