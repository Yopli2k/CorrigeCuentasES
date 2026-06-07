<?php
/**
 * This file is part of CorrigeCuentasES plugin for FacturaScripts.
 * FacturaScripts     Copyright (C) 2015-2026 Carlos Garcia Gomez <carlos@facturascripts.com>
 * CorrigeCuentasES   Copyright (C) 2026 Jose Antonio Cuello Principal <yopli2000@gmail.com>
 *
 * This program and its files are under the terms of the license specified in the LICENSE file.
 */
namespace FacturaScripts\Plugins\CorrigeCuentasES\Lib;

use Exception;
use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Cuenta;
use FacturaScripts\Dinamic\Model\Ejercicio;
use ParseCsv\Csv;

/**
 * Verifies and creates missing accounts (levels 1–4) in the selected exercise
 * based on the default accounting plan CSV for the configured country.
 * After creating missing accounts, it also ensures every account has the
 * correct parent_codcuenta and parent_idcuenta.
 *
 * @author Jose Antonio Cuello Principal <yopli2000@gmail.com>
 */
class AccountFixer
{
    protected const MAX_ACCOUNT_CODE_LENGTH = 4;

    protected DataBase $dataBase;

    protected Ejercicio $exercise;

    public function __construct()
    {
        $this->dataBase = new DataBase();
        $this->exercise = new Ejercicio();
        new Cuenta();
    }

    public function fix(string $codejercicio): bool
    {
        if (false === $this->exercise->load($codejercicio)) {
            Tools::log()->error('exercise-not-found');
            return false;
        }

        $filePath = $this->getDefaultPlanPath();
        if (false === file_exists($filePath)) {
            Tools::log()->warning('file-not-found', ['%fileName%' => $filePath]);
            return false;
        }

        $accounts = $this->readAccountsFromCsv($filePath);
        if (empty($accounts)) {
            return false;
        }

        try {
            $this->dataBase->beginTransaction();

            // Step 1: create accounts missing from the exercise
            $keys = array_keys($accounts);
            foreach ($accounts as $code => $data) {
                $parentCode = $this->searchParent($keys, $code);
                if (false === $this->createAccountIfMissing($code, $data['descripcion'], $parentCode, $data['codcuentaesp'])) {
                    $this->dataBase->rollback();
                    Tools::log()->error('record-save-error');
                    return false;
                }
            }

            // Step 2: ensure every account has the correct parent
            if (false === $this->fixParentAccounts()) {
                $this->dataBase->rollback();
                Tools::log()->error('record-save-error');
                return false;
            }

            $this->dataBase->commit();
        } catch (Exception $ex) {
            $this->dataBase->rollback();
            Tools::log()->error($ex->getLine() . ' -> ' . $ex->getMessage());
            return false;
        }

        Tools::log()->notice('record-updated-correctly');
        return true;
    }

    protected function createAccountIfMissing(string $code, string $descripcion, string $parentCode, ?string $codcuentaesp): bool
    {
        $account = new Cuenta();
        $where = [
            Where::eq('codejercicio', $this->exercise->codejercicio),
            Where::eq('codcuenta', $code),
        ];
        if ($account->loadWhere($where)) {
            return true;
        }

        $account->codcuenta = $code;
        $account->codcuentaesp = empty($codcuentaesp) ? null : $codcuentaesp;
        $account->codejercicio = $this->exercise->codejercicio;
        $account->descripcion = $descripcion;
        $account->parent_codcuenta = empty($parentCode) ? null : $parentCode;
        return $account->save();
    }

    /**
     * Ensures every account (levels 1–4) has the correct parent_codcuenta and
     * parent_idcuenta. The expected parent is always the account whose code is
     * the current code with its last character removed (e.g. 1030 → 103 → 10 → 1).
     * Level-1 accounts (single character) have no parent.
     */
    protected function fixParentAccounts(): bool
    {
        $where = [Where::eq('codejercicio', $this->exercise->codejercicio)];
        $allAccounts = Cuenta::all($where, ['codcuenta' => 'ASC'], 0, 0);

        // Build codcuenta → account map restricted to levels 1–4
        $accountMap = [];
        foreach ($allAccounts as $acc) {
            if (strlen($acc->codcuenta) <= self::MAX_ACCOUNT_CODE_LENGTH) {
                $accountMap[$acc->codcuenta] = $acc;
            }
        }

        foreach ($accountMap as $code => $acc) {
            $expectedParentCode = $this->getExpectedParentCode($code);
            $expectedParentId = ($expectedParentCode !== null && isset($accountMap[$expectedParentCode]))
                ? $accountMap[$expectedParentCode]->idcuenta
                : null;

            $parentCodeOk = $acc->parent_codcuenta === $expectedParentCode;
            $parentIdOk = ($acc->parent_idcuenta === null && $expectedParentId === null)
                || ($acc->parent_idcuenta !== null
                    && $expectedParentId !== null
                    && (int)$acc->parent_idcuenta === (int)$expectedParentId);

            if ($parentCodeOk && $parentIdOk) {
                continue;
            }

            $acc->parent_codcuenta = $expectedParentCode;
            $acc->parent_idcuenta = $expectedParentId;
            if (false === $acc->save()) {
                return false;
            }
        }

        return true;
    }

    protected function getDefaultPlanPath(): string
    {
        $filePath = FS_FOLDER . '/Dinamic/Data/Lang/' . Tools::config('lang') . '/defaultPlan.csv';
        if (file_exists($filePath)) {
            return $filePath;
        }

        $codpais = Tools::settings('default', 'codpais');
        return FS_FOLDER . '/Dinamic/Data/Codpais/' . $codpais . '/defaultPlan.csv';
    }

    /**
     * Returns the expected parent code for the given account code by removing
     * its last character. Returns null for level-1 codes (single character).
     */
    protected function getExpectedParentCode(string $code): ?string
    {
        return strlen($code) > 1 ? substr($code, 0, -1) : null;
    }

    protected function readAccountsFromCsv(string $filePath): array
    {
        $csv = new Csv();
        $csv->auto($filePath);

        if (count($csv->titles) < 2) {
            Tools::log()->warning('csv-file-must-have-at-least-2-columns');
            return [];
        }

        $accounts = [];
        foreach ($csv->data as $row) {
            $code = $row[$csv->titles[0]] ?? $row[0];
            $length = strlen((string)$code);
            if ($length < 1 || $length > self::MAX_ACCOUNT_CODE_LENGTH) {
                continue;
            }

            $accounts[(string)$code] = [
                'descripcion' => $row[$csv->titles[1]] ?? $row[1] ?? '',
                'codcuentaesp' => $row[$csv->titles[2]] ?? $row[2] ?? '',
            ];
        }

        ksort($accounts);
        return $accounts;
    }

    protected function searchParent(array $codes, string $code): string
    {
        $parentCode = '';
        foreach ($codes as $candidate) {
            if ($candidate === $code) {
                continue;
            }

            if (strpos($code, $candidate) === 0 && strlen($candidate) > strlen($parentCode)) {
                $parentCode = $candidate;
            }
        }

        return $parentCode;
    }
}
