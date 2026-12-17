<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\MultiCompanyDemoRecord;

/**
 * Cookie-aware HTTP client for the tests that run against the real server.
 */
trait HttpTestClient
{
    /** @var string */
    private $cookieJar;

    private function baseUrl(): string
    {
        return rtrim((string)(getenv('FS_TEST_BASE_URL') ?: 'http://localhost:8080'), '/');
    }

    private function cookies(): array
    {
        $cookies = [];
        foreach (file($this->cookieJar) ?: [] as $line) {
            $line = str_starts_with($line, '#HttpOnly_') ? substr($line, strlen('#HttpOnly_')) : $line;
            if (empty($line) || $line[0] === '#' || strpos($line, "\t") === false) {
                continue;
            }

            $parts = explode("\t", rtrim($line, "\n"));
            if (count($parts) >= 7) {
                $cookies[$parts[5]] = urldecode($parts[6]);
            }
        }

        return $cookies;
    }

    private function createForeignWarehouse(): Almacen
    {
        $company = new Empresa();
        self::assertTrue($company->load($this->demoCompanyId('atlantico')));

        $warehouse = new Almacen();
        do {
            $warehouse->codalmacen = 'H' . random_int(100, 999);
        } while (null !== Almacen::find($warehouse->codalmacen));
        $warehouse->nombre = 'Foreign warehouse ' . random_int(1000, 9999);
        $warehouse->idempresa = $company->idempresa;
        self::assertTrue($warehouse->save());
        $this->cleanupWarehouses[] = $warehouse;

        return $warehouse;
    }

    private function demoCompanyId(string $key): int
    {
        $record = MultiCompanyDemoRecord::findRecord('company', $key);
        self::assertNotNull($record);

        return (int)$record->idrecord;
    }

    private function demoRecordId(string $entity, string $key): string
    {
        $record = MultiCompanyDemoRecord::findRecord($entity, $key);
        self::assertNotNull($record);

        return $record->idrecord;
    }

    private function demoUserNick(string $key): string
    {
        $record = MultiCompanyDemoRecord::findRecord('user', $key);
        self::assertNotNull($record);

        return $record->idrecord;
    }

    private function login(string $nick, string $password): void
    {
        $response = $this->request('GET', '/login');
        self::assertSame(200, $response['status']);
        self::assertSame(1, preg_match('/name="multireqtoken" value="([^"]+)"/', $response['body'], $matches));

        $response = $this->request('POST', '/login', [
            'action' => 'login',
            'fsNick' => $nick,
            'fsPassword' => $password,
            'multireqtoken' => html_entity_decode($matches[1], ENT_QUOTES),
        ]);
        self::assertContains($response['status'], [302, 303]);
    }

    private function request(
        string $method,
        string $path,
        array $data = [],
        array $headers = [],
        int $timeout = 30
    ): array {
        $handle = curl_init($this->baseUrl() . $path);
        curl_setopt_array($handle, [
            CURLOPT_COOKIEJAR => $this->cookieJar,
            CURLOPT_COOKIEFILE => $this->cookieJar,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => array_merge(['Expect:'], $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
        ]);

        if ('POST' === $method) {
            curl_setopt($handle, CURLOPT_POST, true);
            curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($data));
        }

        $this->endImplicitTransaction();
        $raw = (string)curl_exec($handle);
        $this->endImplicitTransaction();
        // a request cut short keeps running on the server: never carry on as if it had finished
        self::assertSame(0, curl_errno($handle), $method . ' ' . $path . ': ' . curl_error($handle));
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $headerSize = (int)curl_getinfo($handle, CURLINFO_HEADER_SIZE);

        $headersRaw = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);
        $location = '';
        if (preg_match('/^Location:\s*(.+)$/mi', $headersRaw, $matches)) {
            $location = trim($matches[1]);
        }

        return ['body' => $body, 'location' => $location, 'status' => $status];
    }

    private function selectCompanyFromPage(string $html, int $companyId): void
    {
        self::assertGreaterThan(0, preg_match_all('/<form\b.*?<\/form>/s', $html, $forms));
        $token = '';
        foreach ($forms[0] as $form) {
            if (str_contains($form, 'name="idempresa" value="' . $companyId . '"')) {
                preg_match('/name="multireqtoken" value="([^"]+)"/', $form, $matches);
                $token = html_entity_decode($matches[1] ?? '', ENT_QUOTES);
                break;
            }
        }
        self::assertNotSame('', $token);

        $response = $this->request('POST', '/SelectCompany', [
            'action' => 'select',
            'idempresa' => (string)$companyId,
            'multireqtoken' => $token,
        ]);
        self::assertContains($response['status'], [302, 303]);
    }

    private function serverIsReady(): bool
    {
        $handle = curl_init($this->baseUrl() . '/login');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
        ]);
        $result = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        return false !== $result && $status === 200;
    }

    /**
     * The core MySQL engine disables autocommit: commit the implicit
     * transaction of this process so the server sees its fixtures and this
     * process sees what the server wrote.
     */
    private function endImplicitTransaction(): void
    {
        $dataBase = new \FacturaScripts\Core\Base\DataBase();
        if (false === $dataBase->inTransaction() && $dataBase->beginTransaction()) {
            $dataBase->commit();
        }
    }

    private function setCookie(string $name, string $value): void
    {
        $lines = file($this->cookieJar) ?: [];
        foreach ($lines as $index => $line) {
            $raw = str_starts_with($line, '#HttpOnly_') ? substr($line, strlen('#HttpOnly_')) : $line;
            if (empty($raw) || $raw[0] === '#' || strpos($raw, "\t") === false) {
                continue;
            }
            $parts = explode("\t", rtrim($raw, "\n"));
            if (($parts[5] ?? '') === $name) {
                $parts[6] = urlencode($value);
                $lines[$index] = implode("\t", $parts) . "\n";
            }
        }
        file_put_contents($this->cookieJar, implode('', $lines));
    }

    /** Opens a page and returns the native form token of its first form. */
    private function pageToken(string $path): array
    {
        $page = $this->request('GET', $path);
        preg_match('/name="multireqtoken" value="([^"]+)"/', $page['body'], $token);

        return ['page' => $page, 'fields' => ['multireqtoken' => html_entity_decode($token[1] ?? '', ENT_QUOTES)]];
    }

    private function selectCompany(int $companyId): void
    {
        $response = $this->request('GET', '/SelectCompany');
        $this->selectCompanyFromPage($response['body'], $companyId);
    }

    /**
     * Values a browser would submit from the first form with that name or
     * holding a field with that name: inputs, checked boxes, selected options
     * and text areas.
     *
     * @return array<string, string>
     */
    private function formFields(string $html, string $field, ?string $value = null): array
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        $xpath = new \DOMXPath($document);
        foreach ($xpath->query('//form') as $form) {
            $named = $form->getAttribute('name') === $field;
            $match = './/*[@name="' . $field . '"]' . (null === $value ? '' : '[@value="' . $value . '"]');
            if (false === $named && 0 === $xpath->query($match, $form)->length) {
                continue;
            }

            $values = [];
            foreach ($xpath->query('.//input[@name]', $form) as $input) {
                $type = strtolower($input->getAttribute('type'));
                if (in_array($type, ['checkbox', 'radio'], true) && !$input->hasAttribute('checked')) {
                    continue;
                }
                $values[$input->getAttribute('name')] = $input->getAttribute('value');
            }
            foreach ($xpath->query('.//select[@name]', $form) as $select) {
                $selected = $xpath->query('.//option[@selected]', $select)->item(0)
                    ?? $xpath->query('.//option', $select)->item(0);
                $values[$select->getAttribute('name')] = null === $selected ? '' : $selected->getAttribute('value');
            }
            foreach ($xpath->query('.//textarea[@name]', $form) as $area) {
                $values[$area->getAttribute('name')] = $area->textContent;
            }

            return $values;
        }

        return [];
    }
}
