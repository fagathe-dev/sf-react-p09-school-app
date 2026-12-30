<?php

declare(strict_types=1);

namespace App\Service\Quiz\Validator;

/**
 * Contexte de correction d'une tentative :
 * - constantes nommées injectables dans les formules de calcul ;
 * - taux du barème fiscal et social figé sur la tentative (clé → valeur, ex. tva.taux_normal → 20), utilisés par
 *   les questions qui y font référence (`bareme_refs` : variable de formule → clé de taux) ;
 * - Plan Comptable Général (bordereaux) : intitulés des comptes en vigueur et comptes supprimés par le règlement
 *   ANC n° 2022-06 avec leurs remplaçants. Vides quand le PCG n'est pas importé : aucun compte n'est alors refusé.
 */
final readonly class GradingContext
{
    /**
     * @param array<string, float>        $constants       nom => valeur
     * @param array<string, float>        $rates           clé de taux => valeur
     * @param array<string, string>       $pcgLabels       numéro de compte => intitulé
     * @param array<string, list<string>> $deprecatedCodes ancien compte => comptes de remplacement
     */
    public function __construct(
        public array $constants = [],
        public array $rates = [],
        public array $pcgLabels = [],
        public array $deprecatedCodes = [],
    ) {
    }

    /**
     * Variables d'une formule : constantes, paramètres de la question, puis taux référencés.
     *
     * @param array<string, float>  $variables
     * @param array<string, string> $baremeRefs variable => clé de taux
     *
     * @return array<string, float>
     */
    public function variables(array $variables, array $baremeRefs): array
    {
        $resolved = [...$this->constants, ...$variables];
        foreach ($baremeRefs as $variable => $key) {
            if (\is_string($variable) && isset($this->rates[$key])) {
                $resolved[$variable] = $this->rates[$key];
            }
        }

        return $resolved;
    }
}
