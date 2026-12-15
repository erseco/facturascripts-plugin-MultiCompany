<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\FormContextInjector;
use PHPUnit\Framework\TestCase;

final class FormContextInjectorTest extends TestCase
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

    public function testOnlyPostFormsReceiveTheSignedContext(): void
    {
        $company = $this->createCompany('MFA');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        $html = '<html><body><form method="post" action="/a"><input name="x"></form>'
            . '<form method="get" action="/b"></form>'
            . '<form action="/c" method="POST"></form></body></html>';

        $result = FormContextInjector::filter($html);

        self::assertSame(2, substr_count($result, 'name="multicompany_context"'));
        self::assertSame(1, preg_match('/name="multicompany_context" value="([^"]+)"/', $result, $matches));
        self::assertTrue(CompanyContext::validateFormContext(html_entity_decode($matches[1])));
    }

    public function testResetAndPlainContent(): void
    {
        FormContextInjector::reset();
        self::assertSame('', FormContextInjector::filter(''));
        self::assertSame('plain', FormContextInjector::filter('plain'));

        // start() is a no-op in CLI, and reset() must not leave state behind
        FormContextInjector::start();
        FormContextInjector::reset();
        self::assertTrue(true);
    }

    public function testHtmlIsUntouchedWithoutSelection(): void
    {
        $html = '<html><form method="post"></form></html>';
        self::assertSame($html, FormContextInjector::filter($html));
    }

    public function testBinaryContentIsUntouched(): void
    {
        $company = $this->createCompany('MFB');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        $binary = "\x00\xff<html><form method=\"post\">";
        self::assertSame($binary, FormContextInjector::filter($binary));
    }
}
