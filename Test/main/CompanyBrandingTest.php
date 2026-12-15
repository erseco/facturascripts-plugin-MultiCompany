<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyBranding;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyCatalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyLogoStorage;
use PHPUnit\Framework\TestCase;

final class CompanyBrandingTest extends TestCase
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

    public function testDefaultBrandingWithoutContext(): void
    {
        $branding = CompanyBranding::current();
        self::assertSame(0, $branding->companyId);
        self::assertSame('#0d6efd', $branding->color);
        self::assertSame('#ffffff', $branding->contrast);
        self::assertSame('', $branding->logoPath);
        self::assertSame('', $branding->name);
    }

    public function testBrandingUsesCompanyValues(): void
    {
        $company = $this->createCompany('MBA', '#15803d');
        $company->mc_label = 'Teide';
        $company->mc_display_name = 'Teide Application';
        $image = $this->createImageFile();
        $company->mc_idlogo = $image->idfile;
        self::assertTrue($company->save());

        $branding = CompanyBranding::forCompany($company);
        self::assertSame((int)$company->idempresa, $branding->companyId);
        self::assertSame('#15803d', $branding->color);
        self::assertSame('21, 128, 61', $branding->rgb);
        self::assertSame('Teide', $branding->label);
        self::assertSame('Teide Application', $branding->name);
        self::assertStringStartsWith(CompanyLogoStorage::FOLDER, $branding->logoPath);
        self::assertFileExists(FS_FOLDER . '/' . $branding->logoPath);
        self::assertNotEmpty($branding->toArray()['legalName']);
        $other = $this->createCompany('MBX');
        $other->mc_idlogo = $image->idfile;
        self::assertTrue($other->save());
        $company->mc_idlogo = null;
        self::assertTrue($company->save());
        self::assertFileExists(FS_FOLDER . '/' . $branding->logoPath);
        self::assertTrue($other->delete());
        self::assertFileDoesNotExist(FS_FOLDER . '/' . $branding->logoPath);
        self::assertFileExists($image->getFullPath());
    }

    public function testUnsafeLogoIsNotExposed(): void
    {
        $company = $this->createCompany('MBD', '#2563eb');
        $name = 'multicompany-test-' . random_int(100000, 999999) . '.svg';
        file_put_contents(FS_FOLDER . '/MyFiles/' . $name, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $file = new \FacturaScripts\Dinamic\Model\AttachedFile();
        $file->path = $name;
        $file->date = date('Y-m-d');
        $file->hour = date('H:i:s');
        self::assertTrue($file->save());
        $this->cleanup[] = $file;

        $company->mc_idlogo = $file->idfile;
        self::assertFalse($company->save());
        self::assertSame('', CompanyLogoStorage::fromAttachment($file->idfile));
    }

    public function testLogoStorageRejectsMissingFiles(): void
    {
        self::assertSame('', CompanyLogoStorage::fromAttachment(0));
        self::assertSame('', CompanyLogoStorage::fromAttachment(999999));
    }

    public function testCurrentUsesSelectedCompany(): void
    {
        $company = $this->createCompany('MBB', '#b91c1c');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        $branding = CompanyBranding::current();
        self::assertSame((int)$company->idempresa, $branding->companyId);
        self::assertSame('#b91c1c', $branding->color);
    }

    public function testCatalogListsAuthorizedCompanies(): void
    {
        $admin = $this->createAdminUser();
        $company = $this->createCompany('MBC', '#2563eb');
        $this->loginAs($admin);
        $this->useCompanyContext((int)$company->idempresa, $admin->nick, true);

        $items = CompanyCatalog::forUser($admin);
        self::assertNotEmpty($items);

        $found = null;
        foreach ($items as $item) {
            if ((int)$item['companyId'] === (int)$company->idempresa) {
                $found = $item;
            }
        }
        self::assertNotNull($found);
        self::assertTrue($found['selected']);
        self::assertSame($company->nombrecorto, $found['shortName']);

        $selected = CompanyCatalog::selectedCompany();
        self::assertInstanceOf(Empresa::class, $selected);
        self::assertSame((int)$company->idempresa, (int)$selected->idempresa);

        CompanyContext::reset();
        self::assertNull(CompanyCatalog::selectedCompany());
    }
}
