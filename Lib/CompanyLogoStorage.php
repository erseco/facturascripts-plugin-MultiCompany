<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Dinamic\Model\Empresa;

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

    public static function decode(AttachedFile $file): ?\GdImage
    {
        $path = $file->getFullPath();
        if (!$file->isImage() || !is_file($path) || !function_exists('imagecreatefromstring')) {
            return null;
        }
        $bytes = @file_get_contents($path, false, null, 0, 2097153);
        if (!$bytes || strlen($bytes) > 2097152) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        if (
            !$info || max($info[0], $info[1]) > 2048
            || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
        ) {
            return null;
        }

        return @imagecreatefromstring($bytes) ?: null;
    }

    public static function fromAttachment(int $idfile): string
    {
        if ($idfile <= 0) {
            return '';
        }

        return self::sync($idfile);
    }

    public static function prune(): void
    {
        $folder = FS_FOLDER . '/' . self::FOLDER;
        foreach (glob($folder . '/company-logo-*') ?: [] as $path) {
            if (preg_match('/^company-logo-([0-9]+)-[a-f0-9]+\.(png|jpe?g|gif|webp)$/D', basename($path), $match)) {
                self::sync((int)$match[1]);
            }
        }
    }

    private static function sync(int $id): string
    {
        $folder = FS_FOLDER . '/' . self::FOLDER;
        if (!Tools::folderCheckOrCreate($folder)) {
            return '';
        }
        $lock = @fopen($folder . '/.branding.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) {
            return '';
        }
        try {
            $name = '';
            $file = new AttachedFile();
            if (Empresa::findWhere([Where::eq('mc_idlogo', $id)]) && $file->load($id)) {
                $image = self::decode($file);
                if ($image) {
                    imagesavealpha($image, true);
                    ob_start();
                    imagepng($image);
                    $png = ob_get_clean();
                    if ($png) {
                        $name = 'company-logo-' . $id . '-' . hash('sha256', $png) . '.png';
                        $target = $folder . '/' . $name;
                        if (!is_file($target)) {
                            $tmp = tempnam($folder, 'mc-');
                            if (
                                !$tmp || file_put_contents($tmp, $png) !== strlen($png)
                                || !chmod($tmp, 0644) || !rename($tmp, $target)
                            ) {
                                if ($tmp) {
                                    @unlink($tmp);
                                }
                                return '';
                            }
                        }
                    }
                }
            }

            foreach (glob($folder . '/company-logo-' . $id . '-*') ?: [] as $old) {
                if (
                    basename($old) !== $name
                    && preg_match('/-[a-f0-9]{12,64}\.(png|jpe?g|gif|webp)$/D', basename($old))
                ) {
                    @unlink($old);
                }
            }

            return '' === $name ? '' : self::FOLDER . '/' . $name;
        } finally {
            fclose($lock);
        }
    }
}
