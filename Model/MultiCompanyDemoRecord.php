<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Model;

use FacturaScripts\Core\Template\ModelClass;
use FacturaScripts\Core\Template\ModelTrait;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;

/**
 * Demo-only registry of the records created by DemoData.
 *
 * It is the only source of truth about what belongs to the demo: records that
 * are not registered here are never modified or reused by the provisioner.
 */
class MultiCompanyDemoRecord extends ModelClass
{
    use ModelTrait;

    /** @var string Creation timestamp. */
    public $created_at;

    /** @var string Record type (company, user, role, attachment). */
    public $entity;

    /** @var int Primary key. */
    public $id;

    /** @var string Identifier inside the entity (primary key or nick). */
    public $idrecord;

    /** @var string Stable demo key. */
    public $reference;

    public static function findRecord(string $entity, string $reference): ?self
    {
        return self::findWhere([
            Where::eq('entity', $entity),
            Where::eq('reference', $reference),
        ]);
    }

    public static function forget(string $entity, string $reference): void
    {
        $record = self::findRecord($entity, $reference);
        if (null !== $record) {
            $record->delete();
        }
    }

    public static function primaryColumn(): string
    {
        return 'id';
    }

    public static function remember(string $entity, string $reference, string $idrecord): self
    {
        $record = self::findRecord($entity, $reference);
        if (null === $record) {
            $record = new self();
            $record->entity = $entity;
            $record->reference = $reference;
        }

        $record->idrecord = $idrecord;
        $record->created_at = $record->created_at ?: Tools::dateTime();
        if (false === $record->save()) {
            throw new \RuntimeException('multicompany-demo-registry-save-failed');
        }

        return $record;
    }

    public static function tableName(): string
    {
        return 'multicompany_demo';
    }

    public function test(): bool
    {
        $this->entity = trim((string)$this->entity);
        $this->reference = trim((string)$this->reference);
        $this->idrecord = trim((string)$this->idrecord);

        if ('' === $this->entity || '' === $this->reference || '' === $this->idrecord) {
            Tools::log()->warning('multicompany-demo-registry-incomplete');
            return false;
        }

        return parent::test();
    }
}
