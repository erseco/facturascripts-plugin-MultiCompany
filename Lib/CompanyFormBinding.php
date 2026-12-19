<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Contract\AccountingModInterface;
use FacturaScripts\Core\Contract\PurchasesModInterface;
use FacturaScripts\Core\Contract\SalesModInterface;
use FacturaScripts\Core\DataSrc\Almacenes;
use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Model\Base\SalesDocument;
use FacturaScripts\Core\Model\Base\TransformerDocument;
use FacturaScripts\Core\Tools;

/**
 * Binds the native document and accounting-entry forms to the company they
 * were rendered in, through the AjaxForms header mods.
 *
 * Those forms send their fields as JSON and re-render their header with the
 * defaults of the active company on every action: a tab left open in another
 * company would silently become a form of the active one. The header carries
 * a hidden field with its company, and every action of a form rendered in
 * another company is refused. Forms without the field keep the ownership checks.
 */
final class CompanyFormBinding implements SalesModInterface, PurchasesModInterface, AccountingModInterface
{
    public const FIELD = 'multicompany_form_company';

    /** @param mixed $model */
    public function apply(&$model, array $formData): void
    {
        self::check($formData);
    }

    /** @param mixed $model */
    public function applyBefore(&$model, array $formData): void
    {
        self::check($formData);
    }

    public function assets(): void
    {
    }

    public function newBtnFields(): array
    {
        return [];
    }

    public function newFields(): array
    {
        return [self::FIELD];
    }

    public function newModalFields(): array
    {
        return [];
    }

    /** @param mixed $model */
    public function renderField($model, string $field): ?string
    {
        $company = CompanyContext::companyId();
        if (null === $company) {
            return null;
        }
        // Core already filters the warehouse on saved documents.
        if ('codalmacen' === $field && $model instanceof TransformerDocument && !$model->exists()) {
            return self::warehouseField($model, $company);
        }
        if (self::FIELD !== $field) {
            return null;
        }

        // the company the document is being written in, always visible next to its fields
        $branding = CompanyBranding::current();
        $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        return '<div class="col-sm-auto mc-form-company">'
            . '<div class="mb-2">'
            . '<span class="form-label d-block">' . $escape(Tools::trans('company')) . '</span>'
            . '<span class="badge fs-6 fw-normal" style="background-color: ' . $escape($branding->color)
            . '; color: ' . $escape($branding->contrast) . '">' . $escape($branding->name) . '</span>'
            . '<input type="hidden" name="' . self::FIELD . '" value="' . $company . '"/>'
            . '</div>'
            . '</div>';
    }

    private static function warehouseField(TransformerDocument $model, int $company): string
    {
        if (empty($model->subjectColumnValue()) || Almacenes::count() <= 1) {
            return '';
        }

        $action = $model instanceof SalesDocument ? 'salesFormAction' : 'purchasesFormAction';
        $label = Tools::trans('company-warehouse');
        $options = '';
        foreach (Almacenes::all() as $warehouse) {
            if ((int)$warehouse->idempresa !== $company || !$warehouse->activo) {
                continue;
            }
            $selected = $warehouse->codalmacen === $model->codalmacen;
            if ($selected) {
                $label = '<a href="' . htmlspecialchars($warehouse->url()) . '">' . $label . '</a>';
            }
            $options .= '<option value="' . htmlspecialchars($warehouse->codalmacen) . '"'
                . ($selected ? ' selected' : '') . '>' . htmlspecialchars($warehouse->nombre) . '</option>';
        }

        $attributes = $model->editable
            ? 'name="codalmacen" required onchange="return ' . $action . '(\'recalculate\', \'0\');"' : 'disabled';
        return '<div class="col-sm-6 col-md-4 col-lg"><div class="mb-2">' . $label
            . '<select ' . $attributes . ' class="form-select" aria-label="' . Tools::trans('company-warehouse') . '">'
            . '<option value="">-- ' . Tools::trans('select') . ' --</option>' . $options . '</select></div></div>';
    }

    /** @param array<string, mixed> $formData */
    public static function check(array $formData): void
    {
        $company = CompanyContext::companyId();
        if (null === $company || false === array_key_exists(self::FIELD, $formData)) {
            return;
        }

        if ((string)$formData[self::FIELD] !== (string)$company) {
            throw new KernelException('AccessDenied', Tools::trans('multicompany-stale-form'));
        }
    }
}
