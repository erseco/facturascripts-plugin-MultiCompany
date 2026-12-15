<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Dinamic\Model\Empresa;

/**
 * Visual identity of a company: colour, logo and display names.
 *
 * Branding belongs to the company, never to the user. The optional
 * mc_idlogo override is only used by the application shell; the native
 * Empresa::idlogo keeps driving legal PDFs and accounting documents.
 */
final class CompanyBranding
{
    /** @var int */
    public $companyId = 0;

    /** @var string */
    public $color = ColorHelper::DEFAULT_COLOR;

    /** @var string */
    public $contrast = '#ffffff';

    /** @var string */
    public $cifnif = '';

    /** @var string */
    public $label = '';

    /** @var string */
    public $legalName = '';

    /** @var string */
    public $logoPath = '';

    /** @var string */
    public $name = '';

    /** @var string */
    public $rgb = '13, 110, 253';

    public static function current(): self
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId) {
            return new self();
        }

        $company = new Empresa();
        if (false === $company->load($companyId)) {
            return new self();
        }

        return self::forCompany($company);
    }

    public static function forCompany($company): self
    {
        $branding = new self();
        $branding->companyId = (int)$company->idempresa;
        $branding->color = ColorHelper::normalize($company->mc_color ?? null);
        $branding->contrast = ColorHelper::contrast($branding->color);
        $branding->rgb = ColorHelper::rgb($branding->color);
        $branding->cifnif = (string)$company->cifnif;
        $branding->legalName = (string)$company->nombre;
        $branding->label = trim((string)($company->mc_label ?? ''));
        $branding->name = trim((string)($company->mc_display_name ?? ''));
        if ('' === $branding->name) {
            $branding->name = (string)$company->nombrecorto;
        }
        if ('' === $branding->label) {
            $branding->label = (string)$company->nombrecorto;
        }
        $branding->logoPath = self::logoPath(
            (int)($company->mc_idlogo ?? 0),
            (int)$company->idlogo
        );

        return $branding;
    }

    public function toArray(): array
    {
        return [
            'companyId' => $this->companyId,
            'color' => $this->color,
            'contrast' => $this->contrast,
            'cifnif' => $this->cifnif,
            'label' => $this->label,
            'legalName' => $this->legalName,
            'logoPath' => $this->logoPath,
            'name' => $this->name,
            'rgb' => $this->rgb,
        ];
    }

    private static function logoPath(int $overrideId, int $nativeId): string
    {
        if ($overrideId > 0) {
            $publicPath = CompanyLogoStorage::fromAttachment($overrideId);
            if ('' !== $publicPath) {
                return $publicPath;
            }
        }

        if ($nativeId > 0) {
            $file = new AttachedFile();
            if ($file->load($nativeId) && !empty($file->filename)) {
                // short-lived token, never a permanent reusable URL
                return $file->url('auto');
            }
        }

        return '';
    }
}
