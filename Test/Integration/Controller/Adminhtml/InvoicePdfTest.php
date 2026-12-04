<?php

declare(strict_types=1);

namespace MageSuite\Gdpr\Test\Integration\Controller\Adminhtml;

#[
    \Magento\TestFramework\Fixture\AppArea('adminhtml'),
    \Magento\TestFramework\Fixture\DbIsolation(true),
    \Magento\TestFramework\Fixture\AppIsolation(true)
]
class InvoicePdfTest extends AnonymizationTestsCommon
{
    protected const VAT_ID = 'DE123456789';
    protected const BILLING_LASTNAME = 'lastname';

    #[\Magento\TestFramework\Fixture\DataFixture('Magento/Sales/_files/invoice.php')]
    public function testInvoicePdfPrintedThroughActionSuffixAliasHidesBillingAddressWithoutCustomerDataAccess(): void
    {
        $this->denyAccess();

        $pdfContent = $this->renderInvoicePdfThroughPrintAction('printAction');

        $this->assertStringNotContainsString($this->encodeAsPdfText(self::VAT_ID), $pdfContent);
        $this->assertStringNotContainsString($this->encodeAsPdfText(self::BILLING_LASTNAME), $pdfContent);
    }

    #[\Magento\TestFramework\Fixture\DataFixture('Magento/Sales/_files/invoice.php')]
    public function testInvoicePdfShowsBillingAddressWithCustomerDataAccess(): void
    {
        $this->grantAccess();

        $pdfContent = $this->renderInvoicePdfThroughPrintAction('printAction');

        $this->assertStringContainsString($this->encodeAsPdfText(self::VAT_ID), $pdfContent);
        $this->assertStringContainsString($this->encodeAsPdfText(self::BILLING_LASTNAME), $pdfContent);
    }

    protected function renderInvoicePdfThroughPrintAction(string $actionName): string
    {
        $order = $this->objectManager->create(\Magento\Sales\Model\Order::class)->loadByIncrementId('100000001');
        $billingAddress = $order->getBillingAddress();
        $billingAddress->setVatId(self::VAT_ID);
        $this->objectManager->get(\Magento\Sales\Api\OrderAddressRepositoryInterface::class)->save($billingAddress);

        $request = $this->objectManager->get(\Magento\Framework\App\Request\Http::class);
        $request->setRouteName('sales');
        $request->setControllerName('invoice');
        $request->setActionName($actionName);

        $invoiceCollection = $order->getInvoiceCollection();
        $invoiceCollection->setPageSize(1);
        $invoice = $this->objectManager->create(\Magento\Sales\Api\InvoiceRepositoryInterface::class)->get($invoiceCollection->getFirstItem()->getId());
        $pdf = $this->objectManager->create(\Magento\Sales\Model\Order\Pdf\Invoice::class)->getPdf([$invoice]);

        return $pdf->render();
    }

    protected function encodeAsPdfText(string $text): string
    {
        return mb_convert_encoding($text, 'UTF-16BE', 'UTF-8');
    }
}
