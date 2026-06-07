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
 * based on the default accounting plan CSV for the Spanish country plan.
 * After creating missing accounts, it also ensures every account has the
 * correct parent_codcuenta and parent_idcuenta.
 *
 * @author Jose Antonio Cuello Principal <yopli2000@gmail.com>
 */
class AccountFixer
{
    private const DEFAULT_PLAN = FS_FOLDER . '/Dinamic/Data/Codpais/ESP/defaultPlan.csv';

    private const MAX_ACCOUNT_CODE_LENGTH = 4;

    /**
     * Entry point. Reads the default Spanish accounting plan CSV, then creates
     * any accounts missing from the given exercise and fixes parent relationships.
     *
     * @param Ejercicio $exercise  Exercise to verify and fix.
     * @return bool True on success, false on any error.
     */
    public static function exec(Ejercicio $exercise): bool
    {
        if (false === file_exists(self::DEFAULT_PLAN)) {
            Tools::log()->warning('file-not-found', ['%fileName%' => self::DEFAULT_PLAN]);
            return false;
        }

        $accounts = self::readAccountsFromCsv(self::DEFAULT_PLAN);
        if (empty($accounts)) {
            Tools::log()->warning('file-is-empty', ['%fileName%' => self::DEFAULT_PLAN]);
            return false;
        }

        $manager = new self();
        return $manager->fix($exercise, $accounts);
    }

    /**
     * Creates the given account in the exercise if it does not already exist.
     * Uses Cuenta::findWhere to avoid a duplicate load+save cycle.
     *
     * @param Ejercicio $exercise   Exercise the account belongs to.
     * @param string    $code       Account code (1–4 characters).
     * @param string    $parentCode Parent account code, or empty string if none.
     * @param array     $data       Associative array with 'descripcion' and 'codcuentaesp'.
     * @return bool True if the account already existed or was saved successfully.
     */
    protected function createAccountIfMissing(Ejercicio $exercise, string $code, string $parentCode, array $data): bool
    {
        $account = Cuenta::findWhere([
            Where::eq('codejercicio', $exercise->codejercicio),
            Where::eq('codcuenta', $code),
        ]);

        if (is_null($account)) {
            $account = new Cuenta();
            $account->codcuenta = $code;
            $account->codejercicio = $exercise->codejercicio;
            $account->codcuentaesp = empty($data['codcuentaesp']) ? null : $data['codcuentaesp'];
            $account->descripcion = $data['descripcion'];
            $account->parent_codcuenta = empty($parentCode) ? null : $parentCode;
            return $account->save();
        }

        return true;
    }

    /**
     * Runs both fix steps inside a single database transaction:
     *   1. Create any accounts from the plan that are missing in the exercise.
     *   2. Ensure every account has the correct parent_codcuenta and parent_idcuenta.
     *
     * @param Ejercicio $exercise  Exercise to process.
     * @param array     $accounts  Sorted map [code => ['descripcion' => ..., 'codcuentaesp' => ...]].
     * @return bool True on success, false if any step fails or an exception is thrown.
     */
    protected function fix(Ejercicio $exercise, array $accounts): bool
    {
        $dataBase = new DataBase();
        try {
            $dataBase->beginTransaction();

            // Step 1: create accounts missing from the exercise
            $keys = array_keys($accounts);
            foreach ($accounts as $code => $data) {
                $parentCode = $this->searchParent($keys, $code);
                if (false === $this->createAccountIfMissing($exercise, $code, $parentCode, $data)) {
                    $dataBase->rollback();
                    Tools::log()->error('record-save-error');
                    return false;
                }
            }

            // Step 2: ensure every account has the correct parent
            if (false === $this->fixParentAccounts($exercise)) {
                $dataBase->rollback();
                Tools::log()->error('record-save-error');
                return false;
            }

            $dataBase->commit();
        } catch (Exception $ex) {
            $dataBase->rollback();
            Tools::log()->error($ex->getLine() . ' -> ' . $ex->getMessage());
            return false;
        }

        Tools::log()->notice('record-updated-correctly');
        return true;
    }

    /**
     * Iterates all accounts (levels 1–4) of the exercise and corrects
     * parent_codcuenta and parent_idcuenta where needed.
     *
     * The expected parent is always the account whose code equals the current
     * code with its last character removed (e.g. 1030 → 103 → 10 → 1).
     * Level-1 accounts (single character) have no parent (null).
     *
     * @param Ejercicio $exercise  Exercise whose accounts are checked.
     * @return bool True if all accounts were updated successfully.
     */
    protected function fixParentAccounts(Ejercicio $exercise): bool
    {
        $where = [Where::eq('codejercicio', $exercise->codejercicio)];
        $allAccounts = Cuenta::all($where, ['codcuenta' => 'ASC']);

        // Build codcuenta → Cuenta map restricted to levels 1–4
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

    /**
     * Returns the expected parent code for the given account code by removing
     * its last character. Returns null for level-1 codes (single character).
     *
     * @param string $code  Account code to derive the parent from.
     * @return string|null  Parent code, or null if the code has only one character.
     */
    protected function getExpectedParentCode(string $code): ?string
    {
        return strlen($code) > 1 ? substr($code, 0, -1) : null;
    }

    /**
     * Reads account entries from a CSV file and returns them as a sorted map.
     * Skips rows whose code length is outside the range [1, MAX_ACCOUNT_CODE_LENGTH].
     * Expects at least two columns: code and description; a third column for
     * codcuentaesp is optional.
     *
     * @param string $filePath  Absolute path to the CSV file.
     * @return array  Sorted map [code => ['descripcion' => ..., 'codcuentaesp' => ...]],
     *                or an empty array if the file has fewer than two columns.
     */
    private static function readAccountsFromCsv(string $filePath): array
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

    /**
     * Finds the longest code in $codes that is a prefix of $code (excluding
     * $code itself). This is used to determine the immediate parent account
     * when creating a new account from the CSV plan.
     *
     * @param array  $codes  All account codes available in the plan.
     * @param string $code   The code whose parent is being searched.
     * @return string  The parent code, or an empty string if none was found.
     */
    private function searchParent(array $codes, string $code): string
    {
        $parentCode = '';
        foreach ($codes as $candidate) {
            if ($candidate === $code) {
                continue;
            }

            if (str_starts_with($code, $candidate) && strlen($candidate) > strlen($parentCode)) {
                $parentCode = $candidate;
            }
        }

        return $parentCode;
    }
}
