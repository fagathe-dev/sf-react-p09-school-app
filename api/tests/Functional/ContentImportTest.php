<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Course;
use App\Entity\LearningModule;
use App\Entity\MementoBoard;
use App\Entity\Question;
use App\Entity\Track;
use App\Entity\TrackModule;
use App\Enum\QuestionTypeEnum;
use App\Repository\PcgAccountRepository;
use App\Repository\PcgDeprecatedAccountRepository;
use App\Service\Content\ContentImporter;
use App\Service\Quiz\Validator\BordereauValidator;
use App\Service\Quiz\Validator\CalculValidator;
use App\Service\Quiz\Validator\GradingContext;
use App\Service\Quiz\Validator\TableValidator;

/**
 * Import « app:content:sync » sur le contenu figé de tests/Fixtures/content (4 parcours, 8 modules, 7 mémentos).
 */
final class ContentImportTest extends ApiTestCase
{
    private function importer(): ContentImporter
    {
        return static::getContainer()->get(ContentImporter::class);
    }

    private function sourceDir(): string
    {
        return (string) static::getContainer()->getParameter('kernel.project_dir') . '/tests/Fixtures/content';
    }

    public function testFixturesLoadTracksModulesAndMementos(): void
    {
        $em = $this->em();
        self::assertSame(4, $em->getRepository(Track::class)->count(['isActive' => true]));
        self::assertSame(8, $em->getRepository(LearningModule::class)->count(['isActive' => true]));
        self::assertSame(16, $em->getRepository(TrackModule::class)->count(['isActive' => true]));
        self::assertSame(7, $em->getRepository(MementoBoard::class)->count(['isActive' => true]));
        self::assertGreaterThanOrEqual(9, $em->getRepository(Course::class)->count([]));

        // Module partagé : SQL fondamental appartient à trois parcours, optionnel nulle part
        $sql = $em->getRepository(LearningModule::class)->findOneBy(['slug' => 'mod-sql-fondamental']);
        self::assertNotNull($sql);
        self::assertCount(3, $em->getRepository(TrackModule::class)->findBy(['module' => $sql]));

        $minTimeout = (int) $em->createQuery('SELECT MIN(q.timeoutSeconds) FROM ' . Question::class . ' q')->getSingleScalarResult();
        self::assertGreaterThanOrEqual(Question::MIN_TIMEOUT_SECONDS, $minTimeout, 'Délai de réponse minimal de 45 s');
    }

    public function testCodeBlocksSnippetsAndOffAppTpAreImported(): void
    {
        $course = $this->em()->getRepository(Course::class)->findOneBy(['slug' => 'mod-sql-fondamental-ch01-select-filtrer-trier']);
        self::assertNotNull($course);
        $section = $course->getSections()[0];
        self::assertSame('sql', $section['code_block']['language']);
        self::assertStringContainsString('GROUP BY', $section['code_block']['code']);

        $tp = $course->getPractice()['off_app_tp'];
        self::assertSame('shopnova_orders.csv', $tp['dataset_filename']);
        self::assertSame(['DBeaver'], $tp['tools_required']);
        self::assertSame('sql', $tp['solution_code']['language']);
        self::assertNotEmpty($tp['audit_checklist']);
        self::assertNotEmpty($tp['storytelling_restitution']);

        $question = $this->em()->getRepository(Question::class)->findOneBy(['slug' => 'sql-01-1-q2']);
        self::assertSame('sql', $question?->getCodeSnippet()['language'] ?? null);
        self::assertGreaterThanOrEqual(Question::MIN_TIMEOUT_SECONDS + Question::CODE_SNIPPET_EXTRA_SECONDS, $question->getTimeoutSeconds(), 'Temps de lecture du code ajouté');
    }

    public function testReimportingTheSameContentWritesNothing(): void
    {
        $report = $this->importer()->import($this->sourceDir(), apply: false, strict: true);
        self::assertNull($report->getAbortReason());
        self::assertSame([], $report->countByCode(), 'Le contenu de démonstration ne produit ni erreur ni avertissement');
        self::assertSame(0, $report->totalWrites(), json_encode($report->getStats(), \JSON_THROW_ON_ERROR));
    }

    public function testIdsAreStableAcrossImports(): void
    {
        $question = $this->em()->getRepository(Question::class)->findOneBy(['slug' => 'st-01-1-q3']);
        self::assertNotNull($question);
        $id = $question->getId()->toRfc4122();

        $report = $this->importer()->import($this->sourceDir(), apply: true, strict: false);
        self::assertTrue($report->isApplied());
        $this->em()->clear();

        $reloaded = $this->em()->getRepository(Question::class)->findOneBy(['slug' => 'st-01-1-q3']);
        self::assertSame($id, $reloaded?->getId()->toRfc4122());
    }

    public function testModuleLevelTrackDeclarationsCreateLinksAndTracksJsonWins(): void
    {
        $dir = $this->copyFixtures();
        $module = json_decode((string) file_get_contents($dir . '/modules/mod-python-pandas.json'), true, 512, \JSON_THROW_ON_ERROR);
        // Schéma 2.1 : alias module_code / module_title / statut, parcours déclarés dans le module
        $module['module_code'] = $module['code'];
        $module['module_title'] = $module['title'];
        unset($module['code'], $module['title']);
        $module['tracks'] = ['data-analyst', 'chef-de-projet'];
        $module['statut'] = 'optionnel';
        file_put_contents($dir . '/modules/mod-python-pandas.json', json_encode($module, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));

        $report = $this->importer()->import($dir, apply: false, strict: true);
        $this->removeDir($dir);

        self::assertNull($report->getAbortReason(), json_encode($report->countByCode(), \JSON_THROW_ON_ERROR));
        self::assertArrayNotHasKey('SLUG_DUPLICATE', $report->countByCode(), 'data-analyst ↔ pandas déclaré deux fois : tracks.json prévaut sans erreur');
        self::assertSame(1, $report->getStats()['TrackModule']['inserted'] ?? null, 'Nouvelle liaison chef-de-projet ↔ pandas');
    }

    public function testStrictImportRefusesContentErrorsWithoutWriting(): void
    {
        $dir = $this->copyFixtures();
        $file = $dir . '/modules/mod-statistiques-decisionnelles.json';
        $module = json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR);
        $chapter = &$module['chapters'][0];
        $chapter['course']['sections'][0]['explanation'] .= ' Voir {{terme:terme-inexistant}} et {{pcg:6712}}.';
        $chapter['course']['sections'][0]['code_block'] = ['language' => 'cobol', 'code' => 'DISPLAY "X".'];
        $chapter['quiz']['questions'][0]['answer'] = 9999;
        $chapter['practice']['off_app_tp']['dataset_filename'] = '../../etc/passwd';
        $chapter['glossary'][] = ['slug' => 'ecart-type', 'term' => 'Autre définition', 'simple_definition' => 'x', 'technical_definition' => 'y'];
        file_put_contents($file, json_encode($module, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));

        $report = $this->importer()->import($dir, apply: true, strict: true);
        $this->removeDir($dir);

        self::assertFalse($report->isApplied());
        $codes = $report->countByCode();
        foreach (['DSL_UNKNOWN_REF', 'CODE_LANGUAGE_UNSUPPORTED', 'FORMULA_ANSWER_MISMATCH', 'OFF_APP_TP_DATASET_INVALID'] as $code) {
            self::assertArrayHasKey($code, $codes, $code);
        }
        // {{pcg:…}} : balise des contenus comptables, acceptée (vérifiée dans le PCG quand il est importé)
        self::assertArrayNotHasKey('DSL_TAG_UNSUPPORTED', $codes);
        // Terme du glossaire redéfini autrement : signalé, première définition conservée, sans bloquer à lui seul
        self::assertArrayNotHasKey('GLOSSARY_SLUG_CONFLICT', $codes);
        self::assertArrayHasKey('GLOSSARY_SLUG_CONFLICT', $report->countByCode(warnings: true));
    }

    public function testConfigurationAndScriptFilesAreAcceptedAsTpStarters(): void
    {
        $dir = $this->copyFixtures();
        $file = $dir . '/modules/mod-data-engineering-pipelines.json';
        $module = json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR);
        $chapter = &$module['chapters'][0];
        $chapter['course']['sections'][0]['code_block'] = ['language' => 'yaml', 'code' => "models:\n  - name: stg_orders"];
        $chapter['practice']['off_app_tp']['dataset_filename'] = 'dbt_project.yml';
        file_put_contents($file, json_encode($module, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));

        $report = $this->importer()->import($dir, apply: false, strict: true);
        $this->removeDir($dir);

        self::assertSame([], $report->countByCode(), 'YAML et fichier de départ .yml acceptés (affichés / téléchargés, jamais exécutés)');
    }

    public function testAccountingUeFileBecomesDiplomaModulesWithReferentials(): void
    {
        $dir = $this->copyFixtures();
        $json = static fn (array $data): string => json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        file_put_contents($dir . '/tracks-compta.json', $json(['tracks' => [
            ['slug' => 'btscg', 'order' => 11, 'category' => 'compta', 'title' => 'BTS CG', 'level' => 'Bac+2', 'icon' => 'calculator', 'description' => 'BTS'],
        ]]));
        file_put_contents($dir . '/pcg.json', $json([
            'classes' => [['number' => 4, 'title' => 'Comptes de tiers']],
            'accounts' => [['code' => '401', 'label' => 'Fournisseurs', 'classe' => 4], ['code' => '411', 'label' => 'Clients', 'classe' => 4], ['code' => '44571', 'label' => 'TVA collectée', 'classe' => 4], ['code' => '707', 'label' => 'Ventes de marchandises', 'classe' => 7]],
        ]));
        file_put_contents($dir . '/baremes.json', $json([
            'slug' => 'ref-baremes', 'effective_year' => 2026,
            'rates' => ['tva.taux_normal' => ['value' => 20, 'unit' => '%', 'label' => 'TVA taux normal']],
        ]));
        file_put_contents($dir . '/mementos-compta.json', $json(['slug' => 'mementos-compta', 'boards' => [[
            'slug' => 'memento-test-compta', 'order' => 1, 'title' => 'Écritures clés', 'linked_ues' => ['btscg-p01'],
            'blocks' => [
                ['id' => 'b1', 'title' => 'Facture d\'achat', 'note' => 'Net commercial.', 'journal_entries' => [
                    ['side' => 'D', 'account' => '607', 'label' => 'Achats', 'formula' => 'HT'],
                    ['side' => 'C', 'account' => '401', 'label' => 'Fournisseurs', 'formula' => 'TTC'],
                ]],
                ['id' => 'b2', 'title' => 'Régularisations', 'items' => [['label' => 'CCA', 'value' => 'Débit {{pcg:401}}']]],
            ],
            'comparison_table' => ['columns' => ['Statut', 'Associés'], 'rows' => [['SARL', '2 à 100']]],
        ]]]));
        $qcm = static fn (int $n): array => ['slug' => 'q-btscg-p01-p01-c01-0' . $n, 'type' => 'qcm', 'prompt' => 'Compte client ?', 'choices' => ['A. {{pcg:411}}', 'B. {{compte:401}}'], 'answer' => 'A', 'explanation_correct' => 'Le {{pcg:411}}.'];
        file_put_contents($dir . '/modules/btscg-p01.json', $json([
            'diplome' => 'btscg', 'ue_slug' => 'btscg-p01-operations', 'ue_code' => 'P1', 'ue_title' => 'Opérations commerciales', 'statut' => 'obligatoire', 'pole' => 'Comptabilité',
            'quiz_types_autorises' => ['qcm', 'vrai_faux', 'calcul', 'tableau_interactif', 'bordereau'],
            'partie' => [
                'slug' => 'btscg-p01-p01', 'order' => 1, 'title' => 'Partie 1 — Le SIC',
                'cas_de_synthese' => ['slug' => 'cas-p01', 'title' => 'Cas Nova', 'context' => 'SAS Nova.', 'questions' => ['Enregistrer la facture.'], 'correction' => 'Débit {{pcg:607}}.'],
                'chapters' => [[
                    'slug' => 'btscg-p01-p01-c01', 'code' => 'P1.1.1', 'title' => 'Le bilan', 'order' => 1, 'duration_minutes' => 90,
                    'introduction' => ['position_dans_ue' => 'Premier chapitre.', 'utilite_pratique_et_examen' => 'Base de tout.'],
                    'glossary' => [['slug' => 'bilan-compta-test', 'term' => 'Bilan', 'simple_definition' => 'Photo du patrimoine.', 'dcg_definition' => 'Document de synthèse.']],
                    'course' => ['sections' => [['id' => 's1', 'title' => 'Le compte {{pcg:9999}}', 'explanation' => 'TVA à {{taux:tva.taux_normal}} %.']]],
                    'memo' => ['accounts_pcg' => ['{{pcg:411}} Clients'], 'standard_entries' => ['Vente : Débit 411 | Crédit 707.'], 'exam_tips' => ['Équilibrer.']],
                    'synthesis' => ['key_points' => ['Actif = Passif'], 'common_pitfalls' => ['Oublier la TVA.']],
                    'practice' => ['exam_exercise' => ['slug' => 'ex-1', 'title' => 'Examen', 'enonce' => 'Saisir.', 'detailed_correction' => 'Corrigé.']],
                    'quiz' => ['slug' => 'quiz-btscg-p01-p01-c01', 'title' => 'Quiz', 'question_count' => 5, 'questions' => [
                        $qcm(1), $qcm(2), $qcm(3),
                        ['slug' => 'q-btscg-p01-p01-c01-04', 'type' => 'calcul', 'prompt' => 'TVA sur 1 000 € HT ?', 'formula_config' => ['formula' => '1000 * rate / 100', 'bareme_ref' => 'tva.taux_normal', 'unit' => '€'], 'answer' => 200],
                        ['slug' => 'q-btscg-p01-p01-c01-05', 'type' => 'tableau_interactif', 'prompt' => 'Classez.', 'table_config' => [
                            'title' => 'Bêta', 'columns' => ['Titre', 'Profil'],
                            'rows' => [
                                ['label' => 'bêta = 1,5', 'editable' => true, 'expected' => 'Offensif'],
                                ['label' => 'bêta = 0,5', 'editable' => true, 'expected' => 'Défensif'],
                                ['label' => 'Total', 'editable' => true, 'expected' => 36000],
                                ['label' => 'Donné', 'editable' => false, 'value' => 100],
                            ],
                        ], 'answer' => ['row_0' => 'Offensif', 'row_1' => 'Défensif', 'row_2' => 36000]],
                        ['slug' => 'q-btscg-p01-p01-c01-06', 'type' => 'bordereau_comptable', 'prompt' => 'Enregistrez la facture de vente.', 'journal_expected' => 'VE', 'date_piece' => '2026-03-18',
                            'piece_justificative' => ['kind' => 'facture_vente', 'reference' => 'FV-112', 'date' => '2026-03-18', 'issuer' => 'SAS Nova', 'totals' => ['ht' => 3000, 'tva' => 600, 'ttc' => 3600]],
                            'expected_lines' => [
                                ['account' => ['411', '4111'], 'label' => 'Clients', 'debit' => 3600, 'credit' => 0],
                                ['account' => '707', 'label' => 'Ventes de marchandises', 'debit' => 0, 'credit' => 3000],
                                ['account' => '44571', 'label' => 'TVA collectée', 'debit' => 0, 'credit' => 600],
                            ],
                            'explanation_correct' => 'Créance TTC au débit du {{pcg:411}}.'],
                    ]],
                ]],
            ],
        ]));

        $report = $this->importer()->import($dir, apply: true, strict: true);
        $this->removeDir($dir);

        self::assertTrue($report->isApplied(), json_encode($report->countByCode(), \JSON_THROW_ON_ERROR));
        $warnings = $report->countByCode(warnings: true);
        self::assertArrayHasKey('DSL_PCG_UNKNOWN', $warnings, '{{pcg:9999}} absent du PCG : signalé sans bloquer');
        self::assertArrayNotHasKey('DSL_TAUX_UNKNOWN', $warnings);

        $em = $this->em();
        $track = $em->getRepository(Track::class)->findOneBy(['slug' => 'btscg']);
        self::assertSame(Track::CATEGORY_COMPTA, $track?->getCategory());
        $module = $em->getRepository(LearningModule::class)->findOneBy(['slug' => 'btscg-p01-p01']);
        self::assertSame('P1.1', $module?->getCode());
        self::assertSame(['slug' => 'btscg-p01-operations', 'code' => 'P1'], array_intersect_key($module->getUnit() ?? [], ['slug' => 1, 'code' => 1]));
        self::assertSame('Cas Nova', $module->getSynthesisCase()['title'] ?? null);
        self::assertSame(101, $em->getRepository(TrackModule::class)->findOneBy(['slug' => TrackModule::slugFor('btscg', 'btscg-p01-p01')])?->getPosition());

        $course = $em->getRepository(Course::class)->findOneBy(['slug' => 'btscg-p01-p01-c01']);
        self::assertSame(['Équilibrer.'], $course?->getMemo()['exam_tips'] ?? null);
        self::assertSame('exam', $course->getPractice()['exercises'][0]['kind'] ?? null);

        $calcul = $em->getRepository(Question::class)->findOneBy(['slug' => 'q-btscg-p01-p01-c01-04']);
        self::assertSame(['tva.taux_normal'], $calcul?->getBaremeKeys());
        $table = $em->getRepository(Question::class)->findOneBy(['slug' => 'q-btscg-p01-p01-c01-05']);
        $payload = json_encode($table?->getPayload(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('expected', $payload, 'aucune valeur attendue dans la partie servie');
        self::assertSame(['Défensif', 'Offensif'], $table->getPayload()['rows'][0]['cells']['col_1']['options'] ?? null, 'choix triés, jamais dans l\'ordre des lignes');
        self::assertSame('Offensif', $table->getSolution()['cells']['row_0']['col_1']['expected_text'] ?? null);

        // Planche comptable : schéma d'écriture, fiche libellé / valeur, tableau comparatif au format du LMS
        $board = $em->getRepository(MementoBoard::class)->findOneBy(['slug' => 'memento-test-compta']);
        self::assertSame(['journal', 'definitions'], array_column($board?->getBlocks() ?? [], 'type'));
        self::assertSame(['side' => 'C', 'account' => '401', 'label' => 'Fournisseurs', 'amount' => 'TTC'], $board->getBlocks()[0]['entries'][1]);
        self::assertSame(['Statut', 'Associés'], $board->getComparisonTable()['headers'] ?? null);

        // Correction serveur : choix sans casse ni accents, montants à la tolérance près, statut par cellule
        $validator = static::getContainer()->get(TableValidator::class);
        $context = new GradingContext(rates: ['tva.taux_normal' => 20.0]);
        $right = $validator->validate($table, ['cells' => ['row_0' => ['col_1' => 'offensif'], 'row_1' => ['col_1' => 'DÉFENSIF'], 'row_2' => ['col_1' => '36 000,40']]], $context);
        self::assertTrue($right->isCorrect);
        $partial = $validator->validate($table, ['cells' => ['row_0' => ['col_1' => 'Défensif'], 'row_2' => ['col_1' => '36000']]], $context);
        self::assertFalse($partial->isCorrect);
        self::assertEqualsWithDelta(1 / 3, $partial->scoreRatio, 1e-6);
        self::assertSame(['row_0' => ['col_1' => 'wrong'], 'row_1' => ['col_1' => 'empty'], 'row_2' => ['col_1' => 'correct']], $partial->details['cells']);
        self::assertStringNotContainsString('Offensif', json_encode($partial->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE), 'aucune valeur attendue dans le résultat non révélé');
        self::assertSame(['col_1' => 'Offensif'], $validator->expectedSolution($table, $context)['cells']['row_0']);

        // Calcul relié au barème : la variable « rate » prend le taux du barème de la tentative
        self::assertEqualsWithDelta(200.0, static::getContainer()->get(CalculValidator::class)->expectedValue($calcul, $context), 1e-9);
        self::assertEqualsWithDelta(55.0, static::getContainer()->get(CalculValidator::class)->expectedValue($calcul, new GradingContext(rates: ['tva.taux_normal' => 5.5])), 1e-9);

        // Bordereau : partie servie sans écriture attendue, correction serveur avec le PCG importé
        $bordereau = $em->getRepository(Question::class)->findOneBy(['slug' => 'q-btscg-p01-p01-c01-06']);
        self::assertSame(QuestionTypeEnum::Bordereau, $bordereau?->getType());
        $grader = static::getContainer()->get(BordereauValidator::class);
        $served = json_encode($grader->sanitizeForClient($bordereau->getPayload()), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('707', $served);
        self::assertStringContainsString('FV-112', $served, 'la pièce justificative fait partie de l\'énoncé');
        $pcgContext = new GradingContext(
            pcgLabels: static::getContainer()->get(PcgAccountRepository::class)->findLabelsByCode(),
            deprecatedCodes: static::getContainer()->get(PcgDeprecatedAccountRepository::class)->findReplacementsByOldCode(),
        );
        $sheet = static fn (string $journal, array $lines): array => ['journal' => $journal, 'date' => '2026-03-18', 'entries' => [['journal' => $journal, 'lines' => $lines]]];
        $good = $grader->validate($bordereau, $sheet('VE', [
            ['account' => '707', 'label' => 'Ventes', 'side' => 'credit', 'amount' => '3 000,00'],
            ['account' => '411', 'label' => 'Clients', 'side' => 'debit', 'amount' => '3 600,00'],
            ['account' => '44571', 'label' => 'TVA', 'side' => 'credit', 'amount' => '600'],
        ]), $pcgContext);
        self::assertTrue($good->isCorrect, json_encode($good->feedback, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
        $bad = $grader->validate($bordereau, $sheet('AC', [
            ['account' => '411', 'side' => 'credit', 'amount' => '3600'],
            ['account' => '706', 'side' => 'credit', 'amount' => '3000'],
        ]), $pcgContext);
        self::assertSame(['UNBALANCED', 'WRONG_JOURNAL', 'UNKNOWN_ACCOUNT', 'WRONG_SIDE', 'WRONG_ACCOUNT', 'MISSING_LINE'], array_column($bad->feedback, 'code'));
        self::assertSame('Ventes de marchandises', $grader->expectedSolution($bordereau, $pcgContext)['entries'][0]['lines'][1]['label']);

        // Référentiels servis à l'Atelier et à la page PCG (autocomplétion, comptes en T, fiches)
        $token = $this->loginAs($this->createLearner());
        $pcg = $this->request('GET', '/api/referentiels/pcg', token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame(['401', '411', '44571', '707'], array_column($pcg['accounts'] ?? [], 'code'));
        self::assertSame(['number' => 4, 'title' => 'Comptes de tiers'], array_intersect_key($pcg['classes'][0] ?? [], ['number' => 1, 'title' => 1]));
        self::assertSame(4, $pcg['accounts'][0]['classNumber'] ?? null);
        self::assertIsArray($pcg['deprecated'] ?? null);
        $baremes = $this->request('GET', '/api/referentiels/baremes/current', token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame(2026, $baremes['year'] ?? null);
        self::assertEqualsWithDelta(20.0, $baremes['rates']['tva.taux_normal']['value'] ?? null, 1e-9);
        $this->request('GET', '/api/referentiels/pcg');
        self::assertResponseStatusCodeSame(401, 'référentiels réservés aux comptes connectés');

        // Retour au contenu de référence : le diplôme de test est archivé pour les autres tests (archivage voulu :
        // le garde-fou, fait pour un dossier de contenu incomplet, est levé)
        $restored = $this->importer()->import($this->sourceDir(), apply: true, strict: true, maxArchiveRatio: 1.0);
        self::assertTrue($restored->isApplied(), json_encode($restored->countByCode(), \JSON_THROW_ON_ERROR));
        $em->clear();
        self::assertNull($em->getRepository(Track::class)->findOneBy(['slug' => 'btscg', 'isActive' => true]));
    }

    public function testAMissingDirectoryIsRejected(): void
    {
        $report = $this->importer()->import('/dossier/inexistant', apply: true, strict: true);
        self::assertArrayHasKey('SOURCE_NOT_FOUND', $report->countByCode());
        self::assertFalse($report->isApplied());
    }

    private function copyFixtures(): string
    {
        $dir = sys_get_temp_dir() . '/data-school-import-' . bin2hex(random_bytes(4));
        mkdir($dir . '/modules', recursive: true);
        foreach (['tracks.json', 'mementos.json'] as $name) {
            copy($this->sourceDir() . '/' . $name, $dir . '/' . $name);
        }
        foreach (glob($this->sourceDir() . '/modules/*.json') ?: [] as $file) {
            copy($file, $dir . '/modules/' . basename($file));
        }

        return $dir;
    }

    private function removeDir(string $dir): void
    {
        foreach (glob($dir . '/modules/*.json') ?: [] as $file) {
            unlink($file);
        }
        foreach (glob($dir . '/*.json') ?: [] as $file) {
            unlink($file);
        }
        rmdir($dir . '/modules');
        rmdir($dir);
    }
}
