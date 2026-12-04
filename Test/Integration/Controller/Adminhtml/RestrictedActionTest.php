<?php

declare(strict_types=1);

namespace MageSuite\Gdpr\Test\Integration\Controller\Adminhtml;

#[
    \Magento\TestFramework\Fixture\AppArea('adminhtml'),
    \Magento\TestFramework\Fixture\DbIsolation(true),
    \Magento\TestFramework\Fixture\AppIsolation(true)
]
class RestrictedActionTest extends AnonymizationTestsCommon
{
    protected const NEWSLETTER_SUBSCRIBER_GRID_URL = 'backend/newsletter/subscriber/index';

    public function testNewsletterSubscriberGridIsDeniedWithoutCustomerDataAccess(): void
    {
        $this->denyAccess();

        $this->dispatch(self::NEWSLETTER_SUBSCRIBER_GRID_URL);

        $this->assertSame(403, $this->getResponse()->getHttpResponseCode());
    }

    public function testNewsletterSubscriberGridIsAvailableWithCustomerDataAccess(): void
    {
        $this->grantAccess();

        $this->dispatch(self::NEWSLETTER_SUBSCRIBER_GRID_URL);

        $this->assertNotSame(403, $this->getResponse()->getHttpResponseCode());
    }

    public function testNewsletterSubscriberGridLogsOutRevokedSessionInsteadOfDenyingAccess(): void
    {
        $this->denyAccess();
        $this->revokeCurrentAdminSession();

        $this->dispatch(self::NEWSLETTER_SUBSCRIBER_GRID_URL);

        $this->assertFalse($this->_session->isLoggedIn());
        $this->assertRedirect();
    }

    public function testInvoicePrintFromInvoiceGridIsAnonymizedRegardlessOfActionNameCase(): void
    {
        $this->denyAccess();

        $request = $this->objectManager->get(\Magento\Framework\App\Request\Http::class);
        $request->setRouteName('sales');
        $request->setControllerName('invoice');
        $request->setActionName('PRINT');

        $customerDataVisibility = $this->objectManager->get(\MageSuite\Gdpr\Helper\CustomerDataVisibility::class);

        $this->assertTrue($customerDataVisibility->shouldDataBeAnonymized());
    }

    protected function revokeCurrentAdminSession(): void
    {
        $currentAdminSession = $this->objectManager->get(\Magento\Security\Model\AdminSessionsManager::class)->getCurrentSession();
        $currentAdminSession->setStatus(\Magento\Security\Model\AdminSessionInfo::LOGGED_OUT_BY_LOGIN);
        $currentAdminSession->save();
    }
}
