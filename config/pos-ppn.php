<?php

function pos_ppn_rounding_impact()
{
    return query('SELECT COUNT(*) AS sales, COUNT(p.sale_id) AS payments
        FROM pos_sales s LEFT JOIN pos_bill_payments p ON p.sale_id = s.id
        WHERE s.ppn <> ROUND(s.ppn, 0)')->fields;
}

function pos_round_posted_ppn($input, $userId)
{
    $expectedSales = filter_var($input['sales'] ?? '', FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
    $expectedPayments = filter_var($input['payments'] ?? '', FILTER_VALIDATE_INT, array('options' => array('min_range' => 0)));
    if ($expectedSales === false || $expectedPayments === false || ($input['confirm'] ?? '') !== '1') {
        throw new InvalidArgumentException('Periksa ringkasan dan konfirmasi pembulatan PPN.');
    }

    $count = 0;
    db_transaction(function () use ($expectedSales, $expectedPayments, $userId, &$count) {
        query('SELECT code FROM business_units ORDER BY code FOR UPDATE');
        $sales = query("SELECT s.id, s.document_number, s.payment_method, j.id AS journal_id, s.ppn AS old_ppn,
            CAST(ROUND(s.ppn, 0) AS DECIMAL(20,2)) AS new_ppn, s.dpp + s.ppn AS old_gross,
            s.dpp + CAST(ROUND(s.ppn, 0) AS DECIMAL(20,2)) AS new_gross
            FROM pos_sales s LEFT JOIN journal_entries j ON j.id = s.journal_id
                AND j.source_type = 'POS' AND j.source_number = s.document_number
            WHERE s.ppn <> ROUND(s.ppn, 0) ORDER BY s.id FOR UPDATE OF s")->GetArray();
        if (!$sales) return;

        $impact = pos_ppn_rounding_impact();
        if (count($sales) !== $expectedSales || (int) $impact['payments'] !== $expectedPayments) {
            throw new DomainException('Jumlah transaksi atau pembayaran telah berubah. Buka kembali ringkasan pembulatan.');
        }
        foreach ($sales as $sale) {
            pos_apply_sale_ppn($sale, $userId);
            $count++;
        }
    });
    return $count;
}

function pos_apply_sale_ppn($sale, $userId = null)
{
    $number = $sale['document_number'];
    if (!$sale['journal_id'] || (float) $sale['new_gross'] <= 0) {
        throw new DomainException('Periksa jurnal dan total bruto penjualan ' . $number . ' sebelum melakukan pembulatan.');
    }
    pos_round_ppn_journal($sale['journal_id'], $number, 1, 3,
        $sale['old_gross'], $sale['old_ppn'], $sale['new_gross'], $sale['new_ppn']);
    pos_round_ppn_bill($sale);
    query('UPDATE pos_sales SET ppn = ? WHERE id = ?', array($sale['new_ppn'], $sale['id']));
    if ($userId !== null) audit($userId, 'POS_PPN_ROUND', $number . ' ' . $sale['old_ppn'] . '>' . $sale['new_ppn']);
}

function pos_round_ppn_journal($journal, $number, $debitLine, $creditLine, $oldDebit, $oldCredit, $newDebit, $newCredit)
{
    $rows = array_column(query('SELECT line_number, debit, credit FROM journal_lines WHERE journal_id = ?
        ORDER BY line_number FOR UPDATE', array($journal))->GetArray(), null, 'line_number');
    $debit = $rows[$debitLine] ?? null;
    $credit = $rows[$creditLine] ?? null;
    if (!$debit || $debit['debit'] !== $oldDebit || $debit['credit'] !== '0.00'
        || !$credit || $credit['credit'] !== $oldCredit || $credit['debit'] !== '0.00') {
        throw new DomainException('Nominal jurnal ' . $number . ' berbeda dari transaksi. Periksa jurnal tersebut sebelum melakukan pembulatan.');
    }

    query('UPDATE journal_lines SET debit = ? WHERE journal_id = ? AND line_number = ?', array($newDebit, $journal, $debitLine));
    if ($newCredit === '0.00') {
        query('DELETE FROM journal_lines WHERE journal_id = ? AND line_number = ?', array($journal, $creditLine));
    } else {
        query('UPDATE journal_lines SET credit = ? WHERE journal_id = ? AND line_number = ?', array($newCredit, $journal, $creditLine));
    }
    $balance = query('SELECT SUM(debit) = SUM(credit) AS balanced FROM journal_lines WHERE journal_id = ?', array($journal))->fields;
    if (!(int) $balance['balanced']) throw new DomainException('Jurnal ' . $number . ' perlu diseimbangkan sebelum melakukan pembulatan.');
}

function pos_round_ppn_bill($sale)
{
    $id = $sale['id'];
    $number = $sale['document_number'];
    $oldGross = $sale['old_gross'];
    $newGross = $sale['new_gross'];
    $payment = query("SELECT p.document_number, p.action_type, p.gross, p.net, p.fee, j.id AS journal_id,
        CAST(? AS DECIMAL(20,2)) - p.fee AS new_net
        FROM pos_bill_payments p LEFT JOIN journal_entries j ON j.id = p.journal_id AND j.source_number = p.document_number
            AND j.source_type = CASE p.action_type WHEN 'SETTLE_QRIS' THEN 'POS_QRIS' ELSE 'POS_AR' END
        WHERE p.sale_id = ? FOR UPDATE OF p", array($newGross, $id))->fields;

    if ($sale['payment_method'] === 'KREDIT') {
        $receivable = query('SELECT open_amount FROM pos_receivables WHERE sale_id = ? FOR UPDATE', array($id))->fields;
        if (!$receivable || $receivable['open_amount'] !== ($payment ? '0.00' : $oldGross)) {
            throw new DomainException('Saldo piutang ' . $number . ' tidak sesuai dengan transaksi.');
        }
        if (!$payment) query('UPDATE pos_receivables SET open_amount = ? WHERE sale_id = ?', array($newGross, $id));
    } elseif ($sale['payment_method'] === 'QRIS') {
        $queue = query('SELECT amount, status FROM pos_qris_queue WHERE sale_id = ? FOR UPDATE', array($id))->fields;
        if (!$queue || $queue['amount'] !== $oldGross || $queue['status'] !== ($payment ? 'SETTLED' : 'PENDING')) {
            throw new DomainException('Saldo QRIS ' . $number . ' tidak sesuai dengan transaksi.');
        }
        query('UPDATE pos_qris_queue SET amount = ? WHERE sale_id = ?', array($newGross, $id));
    }

    if (!$payment) return;
    $expected = array('KREDIT' => 'RECEIVE_AR', 'QRIS' => 'SETTLE_QRIS');
    if (($expected[$sale['payment_method']] ?? '') !== $payment['action_type'] || !$payment['journal_id']
        || $payment['gross'] !== $oldGross || (float) $payment['new_net'] <= 0) {
        throw new DomainException('Periksa pembayaran ' . $payment['document_number'] . ' sebelum melakukan pembulatan.');
    }
    $creditLine = $payment['action_type'] === 'SETTLE_QRIS' && (float) $payment['fee'] > 0 ? 3 : 2;
    pos_round_ppn_journal($payment['journal_id'], $payment['document_number'], 1, $creditLine,
        $payment['net'], $oldGross, $payment['new_net'], $newGross);
    query('UPDATE pos_bill_payments SET gross = ?, net = ? WHERE sale_id = ?', array($newGross, $payment['new_net'], $id));
}
