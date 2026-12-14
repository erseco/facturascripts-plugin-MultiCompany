<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use PHPUnit\Framework\TestCase;

final class EmpresaBrandingTest extends TestCase
{
    use MultiCompanyFixtures;

    protected function setUp(): void
    {
        $this->setUpFixtures();
    }

    protected function tearDown(): void
    {
        $this->tearDownFixtures();
    }

    public function testInvalidColorIsRejected(): void
    {
        $company = $this->createCompany();
        $company->mc_color = 'red';

        self::assertFalse($company->test());
    }

    public function testValidColorIsNormalized(): void
    {
        $company = $this->createCompany();
        $company->mc_color = '#ABCDEF';

        self::assertTrue($company->test());
        self::assertSame('#abcdef', $company->mc_color);
    }

    public function testLogoMustBeAnImage(): void
    {
        $company = $this->createCompany();
        $text = $this->createTextFile();
        $company->mc_idlogo = $text->idfile;

        self::assertFalse($company->test());
    }

    public function testValidImageLogoIsAccepted(): void
    {
        $company = $this->createCompany();
        $image = $this->createImageFile();
        $company->mc_idlogo = $image->idfile;

        self::assertTrue($company->test());
        self::assertTrue($company->save());
    }

    public function testEmptyBrandingIsAccepted(): void
    {
        $company = $this->createCompany();
        $company->mc_color = null;
        $company->mc_idlogo = null;
        $company->mc_label = null;
        $company->mc_display_name = null;

        self::assertTrue($company->test());
    }
}
