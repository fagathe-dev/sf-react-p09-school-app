<?php

declare(strict_types=1);

namespace App\Service\Quiz;

use Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\ExpressionLanguage\SyntaxError;

/**
 * Évalue les formules des questions de calcul côté serveur, en liste blanche :
 * opérateurs + - * / ** et parenthèses, fonctions round, min, max, abs, floor, ceil, sqrt, variables nommées.
 * Jamais d'eval() : ExpressionLanguage n'exécute que ce qui est déclaré ici.
 */
final class FormulaEvaluator
{
    private const string ALLOWED_PATTERN = '/^[a-z0-9_ .,+\-*\/()]+$/i';

    private readonly ExpressionLanguage $language;

    public function __construct()
    {
        $this->language = new ExpressionLanguage();
        $functions = [
            'round' => static fn (float|int $value, int $precision = 0): float => round((float) $value, $precision),
            'min' => static fn (float|int ...$values): float => (float) min($values),
            'max' => static fn (float|int ...$values): float => (float) max($values),
            'abs' => static fn (float|int $value): float => abs((float) $value),
            'floor' => static fn (float|int $value): float => floor((float) $value),
            'ceil' => static fn (float|int $value): float => ceil((float) $value),
            // Racine carrée (écart-type, PERT…) : refusée sur un nombre négatif plutôt que de renvoyer NAN
            'sqrt' => static fn (float|int $value): float => $value >= 0 ? sqrt((float) $value) : throw new \InvalidArgumentException('Racine carrée d\'un nombre négatif.'),
        ];
        foreach ($functions as $name => $callable) {
            $this->language->register(
                $name,
                static fn (): string => throw new \LogicException('La compilation des formules est désactivée.'),
                static fn (array $variables, float|int ...$args): float => $callable(...$args),
            );
        }
    }

    /**
     * @param array<string, float|int> $variables
     *
     * @throws FormulaException si la formule est invalide ou ne peut pas être évaluée
     */
    public function evaluate(string $formula, array $variables): float
    {
        $this->assertAllowed($formula);
        try {
            $result = $this->language->evaluate($formula, $variables);
        } catch (SyntaxError $e) {
            throw new FormulaException(\sprintf('Formule invalide « %s » : %s', $formula, $e->getMessage()), previous: $e);
        } catch (\DivisionByZeroError $e) {
            throw new FormulaException(\sprintf('Division par zéro dans « %s ».', $formula), previous: $e);
        } catch (\Throwable $e) {
            throw new FormulaException(\sprintf('Formule non évaluable « %s » : %s', $formula, $e->getMessage()), previous: $e);
        }
        if (!is_numeric($result) || !is_finite((float) $result)) {
            throw new FormulaException(\sprintf('La formule « %s » ne produit pas un nombre.', $formula));
        }

        return (float) $result;
    }

    /**
     * Vérifie la syntaxe et les noms utilisés, sans évaluer.
     *
     * @param list<string> $names
     *
     * @throws FormulaException
     */
    public function lint(string $formula, array $names): void
    {
        $this->assertAllowed($formula);
        try {
            $this->language->lint($formula, $names);
        } catch (SyntaxError $e) {
            throw new FormulaException(\sprintf('Formule invalide « %s » : %s', $formula, $e->getMessage()), previous: $e);
        }
    }

    private function assertAllowed(string $formula): void
    {
        if ('' === trim($formula) || 1 !== preg_match(self::ALLOWED_PATTERN, $formula)) {
            throw new FormulaException(\sprintf('Caractères non autorisés dans la formule « %s ».', $formula));
        }
    }
}
