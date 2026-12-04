<?php

declare(strict_types=1);

namespace MageSuite\Gdpr\Model\Authorization;

class IsActionRestricted
{
    public function __construct(
        protected \MageSuite\Gdpr\Helper\CustomerDataVisibility $customerDataVisibilityHelper,
        protected \Magento\Backend\Model\Auth\Session $authSession,
        /** @var string[] */
        protected array $restrictedActionPrefixes = []
    ) {}

    public function execute(string $fullActionName): bool
    {
        if (!$this->authSession->isLoggedIn() || $this->customerDataVisibilityHelper->canSeeCustomerData()) {
            return false;
        }

        return $this->matchesRestrictedActionPrefix(strtolower($fullActionName));
    }

    protected function matchesRestrictedActionPrefix(string $fullActionName): bool
    {
        foreach ($this->restrictedActionPrefixes as $restrictedActionPrefix) {
            if (str_starts_with($fullActionName, strtolower($restrictedActionPrefix))) {
                return true;
            }
        }

        return false;
    }
}
