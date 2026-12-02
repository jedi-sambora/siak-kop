<?php

function usp_transaction_types()
{
    return query('SELECT code, name, posting_rule, account_code, active, revision FROM usp_transaction_types ORDER BY name, code');
}

function usp_deposit_accounts()
{
    return query("SELECT code, name FROM coa_accounts WHERE category IN ('KEWAJIBAN', 'EKUITAS') ORDER BY code");
}

function usp_save_type($input, $userId)
{
    $code = strtoupper(usp_text_input($input, 'code'));
    $name = usp_text_input($input, 'name');
    $rule = usp_text_input($input, 'posting_rule');
    $rules = usp_posting_rules();
    $active = $input['active'] ?? '';
    if (!preg_match('/\A[A-Z0-9][A-Z0-9-]{0,23}\z/', $code) || !preg_match('/\A[^\p{C}]{1,80}\z/u', $name)
        || !array_key_exists($rule, $rules) || !in_array($active, array('0', '1'), true)) {
        throw new InvalidArgumentException('Periksa kode, nama, aturan jurnal, dan status jenis transaksi.');
    }
    $account = $rules[$rule] ?? usp_text_input($input, 'account_code');
    $revision = usp_text_input($input, 'revision');
    db_transaction(function () use ($code, $name, $rule, $account, $active, $revision, $userId) {
        $existing = query('SELECT revision FROM usp_transaction_types WHERE code = ? FOR UPDATE', array($code))->fields;
        if (!$existing && $revision !== '') throw new DomainException('Jenis transaksi tidak ditemukan.');
        if ($existing && (string) $existing['revision'] !== $revision) {
            throw new DomainException('Kode sudah digunakan atau jenis transaksi telah berubah. Muat ulang master.');
        }
        if (query('SELECT code FROM usp_transaction_types WHERE name = ? AND code <> ?', array($name, $code))->fields) {
            throw new DomainException('Nama jenis transaksi sudah digunakan.');
        }
        $coa = query('SELECT category FROM coa_accounts WHERE code = ?', array($account))->fields;
        if (!$coa || ($rule === 'DEPOSIT' && !in_array($coa['category'], array('KEWAJIBAN', 'EKUITAS'), true))) {
            throw new InvalidArgumentException('Pilih akun COA yang tersedia dan sesuai dengan aturan jurnal.');
        }
        if ($existing) {
            query('UPDATE usp_transaction_types SET name = ?, posting_rule = ?, account_code = ?, active = ?, revision = revision + 1
                WHERE code = ?', array($name, $rule, $account, $active, $code));
        } else {
            query('INSERT INTO usp_transaction_types (code, name, posting_rule, account_code, active) VALUES (?, ?, ?, ?, ?)',
                array($code, $name, $rule, $account, $active));
        }
        audit($userId, $existing ? 'USP_TYPE_UPDATE' : 'USP_TYPE_CREATE', $code);
    });
}
