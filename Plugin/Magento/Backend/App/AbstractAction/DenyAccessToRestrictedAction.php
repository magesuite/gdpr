<?php

declare(strict_types=1);

namespace MageSuite\Gdpr\Plugin\Magento\Backend\App\AbstractAction;

class DenyAccessToRestrictedAction
{
    public function __construct(
        protected \MageSuite\Gdpr\Model\Authorization\IsActionRestricted $isActionRestricted,
        protected \Magento\Framework\App\ViewInterface $view
    ) {}

    public function aroundDispatch(
        \Magento\Backend\App\AbstractAction $subject,
        callable $proceed,
        \Magento\Framework\App\RequestInterface $request
    ): \Magento\Framework\App\ResponseInterface|\Magento\Framework\Controller\ResultInterface {
        if (!$this->isActionRestricted->execute($request->getFullActionName())) {
            return $proceed($request);
        }

        $response = $subject->getResponse();
        $response->setStatusHeader(403, '1.1', 'Forbidden');
        $this->view->loadLayout(['default', 'adminhtml_denied'], true, true, false);
        $this->view->renderLayout();

        return $response;
    }
}
