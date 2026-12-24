<?php

declare(strict_types=1);

use App\Modules\Accounting\Services\Banking\StatementParser;

/*
 * Sprint 33A (ADR-0090): statements as South African banks export them.
 * The layouts below follow each bank's export columns; the transactions are made up.
 */
it('reads amounts the way banks write them', function (string $in, ?int $cents): void {
    expect(StatementParser::amount($in))->toBe($cents);
})->with([
    ['1234.56', 123456], ['-1,234.56', -123456], ['1 234,56', 123456], ['R 1 234.56', 123456], ['(500.00)', -50000],
    ['500.00 Dr', -50000], ['500.00 Cr', 50000], ['+75', 7500], ['1.234.567,8', 123456780], ['-0.50', -50], ['abc', null], ['', null],
    ["12\u{00A0}000.00", 1200000], ['ZAR 99.99', 9999],
]);

it('reads dates the way banks write them, day before month', function (string $in, ?string $out): void {
    expect(StatementParser::date($in))->toBe($out);
})->with([
    ['2026/12/24', '2026-12-24'], ['24/12/2026', '2026-12-24'], ['03/04/2026', '2026-04-03'], ['24 Dec 2026', '2026-12-24'],
    ['20261224', '2026-12-24'], ['2026-12-24', '2026-12-24'], ['31/02/2026', null], ['Opening balance', null], ['1899/01/01', null],
]);

it('reads an FNB-style CSV with preamble lines and one amount column', function (): void {
    $csv = "2,ACC-NO,'62xxxxxx123','Business Account'\n3,'Statement Period','01 Nov 2026','30 Nov 2026'\n\n"
        ."Date,Amount,Balance,Description\n"
        ."2026/11/03,15000.00,25000.00,MAGTAPE CREDIT ACME CONSTRUCTION INV-0042\n"
        ."2026/11/05,-1450.50,23549.50,POS PURCHASE BUILDERS WAREHOUSE\n"
        ."2026/11/05,-1450.50,22099.00,POS PURCHASE BUILDERS WAREHOUSE\n";
    $r = (new StatementParser)->parse($csv);
    expect($r['format'])->toBe('csv')->and($r['errors'])->toBe([])->and($r['lines'])->toHaveCount(3)
        ->and($r['lines'][0])->toMatchArray(['date' => '2026-11-03', 'amount_minor' => 1500000, 'balance_minor' => 2500000])
        ->and($r['lines'][1]['amount_minor'])->toBe(-145050);
});

it('reads a Capitec-style CSV with money in, money out and a separate fee', function (): void {
    $csv = "Nr,Account,Posting Date,Transaction Date,Description,Original Description,Parent Category,Category,Money In,Money Out,Fee,Balance\n"
        ."1,1234,24/11/2026,24/11/2026,Payment Received: J Mokoena,Payment Received,Income,Other,2500.00,,,4500.00\n"
        ."2,1234,25/11/2026,25/11/2026,Eskom prepaid,Prepaid Electricity,Home,Electricity,,-800.00,-2.00,3698.00\n";
    $r = (new StatementParser)->parse($csv);
    expect($r['lines'])->toHaveCount(2)
        ->and($r['lines'][0])->toMatchArray(['date' => '2026-11-24', 'amount_minor' => 250000, 'description' => 'Payment Received: J Mokoena'])
        ->and($r['lines'][1]['amount_minor'])->toBe(-80200); // R800 plus the R2 fee
});

it('reads a semicolon CSV with debit and credit columns and comma decimals (Absa style)', function (): void {
    $csv = "Transaction Date;Description;Debit;Credit;Balance\n01/12/2026;Monthly account fee;125,00;;9 875,00\n02/12/2026;Deposit Julocode;;10 000,00;19 875,00\nTotals;;125,00;10 000,00;\n";
    $r = (new StatementParser)->parse($csv);
    expect($r['errors'])->toBe([])->and(array_column($r['lines'], 'amount_minor'))->toBe([-12500, 1000000]);
});

it('guesses columns when there is no header, and lets a person correct them', function (): void {
    $csv = "15/11/2026,Rent Sandton office,-18000.00,32000.00\n16/11/2026,Client payment Gatsheni,5000.00,37000.00\n";
    $r = (new StatementParser)->parse($csv);
    expect(array_column($r['lines'], 'amount_minor'))->toBe([-1800000, 500000])->and($r['lines'][0]['balance_minor'])->toBe(3200000);

    $fixed = (new StatementParser)->parse("Posted,What,Value\n2026-11-15,Rent,100\n", ['date' => 0, 'description' => 1, 'reference' => null, 'amount' => 2, 'money_in' => null, 'money_out' => null, 'fee' => null, 'balance' => null]);
    expect($fixed['lines'][0]['amount_minor'])->toBe(10000);
});

it('says which rows it couldn’t read instead of dropping them', function (): void {
    $r = (new StatementParser)->parse("Date,Description,Amount\n2026/11/01,Fine,10.00\n2026/13/45,Bad date row,5.00\n2026/11/02,Bad amount,abc\n");
    expect($r['lines'])->toHaveCount(1)->and($r['errors'])->toHaveCount(2)->and($r['errors'][1]['problem'])->toContain('amount');
    expect((new StatementParser)->parse("Nothing,useful\nhere,at all\n")['errors'][0]['problem'])->toContain('Pick them below');
});

it('reads OFX version 1 (SGML) and version 2 (XML) with the bank’s transaction ids', function (): void {
    $v1 = "OFXHEADER:100\nDATA:OFXSGML\n\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS><BANKTRANLIST>\n"
        ."<STMTTRN><TRNTYPE>CREDIT<DTPOSTED>20261103120000<TRNAMT>15000.00<FITID>20261103001<NAME>ACME CONSTRUCTION<MEMO>INV-0042\n"
        ."<STMTTRN><TRNTYPE>DEBIT<DTPOSTED>20261105<TRNAMT>-1450.50<FITID>20261105002<NAME>BUILDERS &amp; CO\n"
        .'</BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>';
    $r = (new StatementParser)->parse($v1);
    expect($r['format'])->toBe('ofx')->and($r['lines'])->toHaveCount(2)
        ->and($r['lines'][0])->toMatchArray(['date' => '2026-11-03', 'amount_minor' => 1500000, 'fitid' => '20261103001', 'description' => 'ACME CONSTRUCTION · INV-0042'])
        ->and($r['lines'][1]['description'])->toBe('BUILDERS & CO');

    $v2 = '<?xml version="1.0"?><?OFX OFXHEADER="200" VERSION="220"?><OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS><BANKTRANLIST>'
        .'<STMTTRN><TRNTYPE>DEBIT</TRNTYPE><DTPOSTED>20261201</DTPOSTED><TRNAMT>-125.00</TRNAMT><FITID>A1</FITID><NAME>Service fee</NAME></STMTTRN>'
        .'</BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>';
    expect((new StatementParser)->parse($v2)['lines'][0])->toMatchArray(['amount_minor' => -12500, 'fitid' => 'A1']);
});

it('copes with a byte-order mark and Windows-1252 text', function (): void {
    $csv = "\xEF\xBB\xBFDate,Description,Amount\n2026/11/01,Caf\xE9 Soweto,-45.00\n";
    expect((new StatementParser)->parse($csv)['lines'][0]['description'])->toBe('Café Soweto');
});
