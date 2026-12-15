<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Dinamic\Model\MultiCompanyDemoRecord;
use PHPUnit\Framework\TestCase;

final class MultiCompanyDemoRecordTest extends TestCase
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

    public function testRegistryLifecycle(): void
    {
        $reference = 'test-' . random_int(100000, 999999);
        $record = MultiCompanyDemoRecord::remember('test', $reference, 'value-1');
        self::assertTrue($record->exists());
        self::assertSame($record->id, MultiCompanyDemoRecord::findRecord('test', $reference)->id);

        $updated = MultiCompanyDemoRecord::remember('test', $reference, 'value-2');
        self::assertSame((int)$record->id, (int)$updated->id);
        self::assertSame('value-2', MultiCompanyDemoRecord::findRecord('test', $reference)->idrecord);

        MultiCompanyDemoRecord::forget('test', $reference);
        self::assertNull(MultiCompanyDemoRecord::findRecord('test', $reference));

        // forgetting a missing record is a no-op
        MultiCompanyDemoRecord::forget('test', $reference);
        self::assertNull(MultiCompanyDemoRecord::findRecord('test', $reference));
    }

    public function testValidationNormalizesValues(): void
    {
        $record = new MultiCompanyDemoRecord();
        self::assertFalse($record->test());

        $record->entity = ' entity ';
        $record->reference = ' reference ';
        $record->idrecord = ' id ';
        self::assertTrue($record->test());
        self::assertSame('entity', $record->entity);
        self::assertSame('reference', $record->reference);
        self::assertSame('id', $record->idrecord);
        self::assertSame('id', $record::primaryColumn());
        self::assertSame('multicompany_demo', $record::tableName());
    }
}
