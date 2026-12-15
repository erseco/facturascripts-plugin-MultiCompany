<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\AttachedFile;

/**
 * Copies a company branding image to a dedicated public folder.
 *
 * Branding logos are public by nature (they are rendered in the navigation
 * bar), while the general attachment library can contain confidential
 * documents. Only an explicitly configured branding image is copied, with a
 * validated image extension, and the original attachment is never exposed by
 * a permanent reusable token.
 */
final class CompanyLogoStorage
{
    public const FOLDER = 'MyFiles/Public/multicompany-branding';

    private const ALLOWED_EXTENSIONS = ['gif', 'jpeg', 'jpg', 'png', 'webp'];

    public static function fromAttachment(int $idfile): string
    {
        if (empty($idfile)) {
            return '';
        }

        $file = new AttachedFile();
        if (false === $file->load($idfile) || false === $file->isImage()) {
            return '';
        }

        $extension = strtolower($file->getExtension());
        if (false === in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            return '';
        }

        $source = $file->getFullPath();
        if (false === is_file($source)) {
            return '';
        }

        $folder = FS_FOLDER . '/' . self::FOLDER;
        if (false === Tools::folderCheckOrCreate($folder)) {
            return '';
        }

        $hash = substr(sha1($idfile . '|' . filesize($source) . '|' . filemtime($source)), 0, 12);
        $name = 'company-logo-' . $idfile . '-' . $hash . '.' . $extension;
        $target = $folder . '/' . $name;

        if (false === is_file($target) && false === copy($source, $target)) {
            return '';
        }
        @chmod($target, 0644);

        // remove previous copies of the same attachment
        foreach ((array)glob($folder . '/company-logo-' . $idfile . '-*') as $oldFile) {
            if (is_string($oldFile) && basename($oldFile) !== $name) {
                @unlink($oldFile);
            }
        }

        return self::FOLDER . '/' . $name;
    }
}
