<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Dinamic\Model\Asiento;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\MultiCompanyUserCompany;
use FacturaScripts\Plugins\MultiCompany\Lib\SecurityMigration;
use FacturaScripts\Plugins\MultiCompany\Lib\SelectionSecret;
use FacturaScripts\Plugins\MultiCompany\Lib\SelectionToken;
use PHPUnit\Framework\TestCase;

final class SecurityMigrationTest extends TestCase
{
    use MultiCompanyFixtures;

    protected function setUp(): void
    {
        $this->setUpFixtures();
    }

    protected function tearDown(): void
    {
        $path = FS_FOLDER . '/MyFiles/' . SecurityMigration::LEGACY_FILE;
        if (is_file($path)) {
            @unlink($path);
        }
        $this->tearDownFixtures();
    }

    public function testMigrationRemovesLegacySecretRotatesKeyAndPreservesData(): void
    {
        $company = $this->createCompany('MSA', '#123456');
        $user = $this->createUser();
        $assignment = $this->assign($user, $company);
        $exercise = $this->createExercise($company);

        $entry = new Asiento();
        $entry->codejercicio = $exercise->codejercicio;
        $entry->idempresa = $company->idempresa;
        $entry->concepto = 'Migration test entry';
        $entry->fecha = date('Y-m-d');
        $entry->numero = '1';
        self::assertTrue($entry->save());
        $this->cleanup[] = $entry;

        $legacySecret = str_repeat('ab', 32);
        file_put_contents(FS_FOLDER . '/MyFiles/' . SecurityMigration::LEGACY_FILE, $legacySecret);

        $nick = $user->nick;
        $logKey = $user->logkey;
        $forged = $this->forgeToken($company->idempresa, $nick, $logKey, $legacySecret);
        self::assertNull(SelectionToken::validate($forged, $nick, $logKey));

        self::assertTrue(SecurityMigration::run());
        self::assertFalse(SecurityMigration::run(), 'migration must be idempotent');
        self::assertFileDoesNotExist(FS_FOLDER . '/MyFiles/' . SecurityMigration::LEGACY_FILE);
        self::assertNotSame($legacySecret, SelectionSecret::get());
        self::assertNull(
            SelectionToken::validate($forged, $nick, $logKey),
            'tokens signed with the exposed secret must be rejected'
        );

        $reloaded = new Empresa();
        self::assertTrue($reloaded->load((int)$company->idempresa));
        self::assertSame('#123456', $reloaded->mc_color, 'branding must be preserved');

        $reloadedAssignment = new MultiCompanyUserCompany();
        self::assertTrue($reloadedAssignment->load((int)$assignment->id));
        self::assertSame($user->nick, $reloadedAssignment->nick, 'assignments must be preserved');

        $reloadedEntry = new Asiento();
        self::assertTrue($reloadedEntry->load((int)$entry->idasiento));
        self::assertSame('Migration test entry', $reloadedEntry->concepto, 'accounting records must be preserved');
    }

    private function createExercise(Empresa $company): Ejercicio
    {
        $exercise = new Ejercicio();
        do {
            $code = 'S' . random_int(100, 999);
        } while (null !== Ejercicio::find($code));
        $exercise->codejercicio = $code;
        $exercise->nombre = 'Migration exercise';
        $exercise->idempresa = $company->idempresa;
        $exercise->fechainicio = date('Y') . '-01-01';
        $exercise->fechafin = date('Y') . '-12-31';
        $exercise->longsubcuenta = 10;
        self::assertTrue($exercise->save());
        $this->cleanup[] = $exercise;

        return $exercise;
    }

    private function forgeToken(int $companyId, string $nick, string $logKey, string $secret): string
    {
        $payload = implode('|', [
            'v2',
            $companyId,
            time() + 3600,
            'legacy-generation',
            hash('sha256', 'nick|' . $nick),
            hash('sha256', 'logkey|' . $logKey),
        ]);
        $signature = hash_hmac('sha256', SelectionToken::PURPOSE . '|' . $payload, $secret);

        return $payload . '|' . $signature;
    }
}
