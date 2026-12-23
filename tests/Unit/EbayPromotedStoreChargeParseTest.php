<?php

namespace Tests\Unit;

use App\Services\EbayPromotedStoreChargeService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class EbayPromotedStoreChargeParseTest extends TestCase
{
    private const RESPONSE = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<GetAccountResponse xmlns="urn:ebay:apis:eBLBaseComponents">
  <Ack>Success</Ack>
  <AccountEntries>
    <AccountEntry>
      <AccountDetailsEntryType>PromotedDisplayFee</AccountDetailsEntryType>
      <Date>2026-12-19T13:39:34.348Z</Date>
      <GrossDetailAmount currencyID="USD">1.22</GrossDetailAmount>
      <ItemID>0</ItemID>
      <Memo>Campaign: 168738205013. Clicks Date: 2026-12-18 (America/Phoenix). Total Clicks: 4. Average CPC: $0.31</Memo>
      <RefNumber>123456789</RefNumber>
    </AccountEntry>
    <AccountEntry>
      <AccountDetailsEntryType>FeeAd</AccountDetailsEntryType>
      <Date>2026-12-19T13:40:00.000Z</Date>
      <GrossDetailAmount currencyID="USD">9.99</GrossDetailAmount>
    </AccountEntry>
  </AccountEntries>
  <PaginationResult><TotalNumberOfPages>2</TotalNumberOfPages></PaginationResult>
</GetAccountResponse>
XML;

    public function test_it_keeps_only_promoted_stores_charges_and_reads_the_memo(): void
    {
        $result = EbayPromotedStoreChargeService::parseResponse(self::RESPONSE);

        $this->assertSame(2, $result['pages']);
        $this->assertCount(1, $result['entries']);
        $this->assertSame('USD', $result['entries'][0]['Currency']);

        $row = EbayPromotedStoreChargeService::toRow('ebay1', $result['entries'][0]);

        $this->assertSame('123456789', $row['entry_key']);
        $this->assertSame('2026-12-19 13:39:34', $row['entry_date']);
        $this->assertSame('168738205013', $row['campaign_id']);
        $this->assertSame('2026-12-18', $row['click_date']);
        $this->assertSame('4', $row['clicks']);
        $this->assertSame('0.31', $row['avg_cpc']);
        $this->assertSame(1.22, $row['amount']);
    }

    public function test_a_credit_reduces_spend(): void
    {
        $row = EbayPromotedStoreChargeService::toRow('ebay1', [
            'AccountDetailsEntryType' => 'PromotedDisplayFeeCredit',
            'GrossDetailAmount' => '2.50',
        ]);

        $this->assertSame(-2.5, $row['amount']);
    }

    public function test_an_ebay_failure_is_an_error_not_an_empty_result(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Token expired');

        EbayPromotedStoreChargeService::parseResponse(
            '<GetAccountResponse xmlns="urn:ebay:apis:eBLBaseComponents"><Ack>Failure</Ack><Errors><LongMessage>Token expired</LongMessage></Errors></GetAccountResponse>'
        );
    }
}
