<?php

declare(strict_types=1);

namespace MageSuite\Gdpr\Helper;

class CustomerDataVisibility
{
    public function __construct(
        protected \Magento\Framework\AuthorizationInterface $authorization,
        protected \Magento\Framework\App\Request\Http $request,
        protected \Magento\Framework\App\State $state,
        protected \MageSuite\Gdpr\Model\Authorization\CanAccessCustomerData $canAccessCustomerData,
        /** @var \MageSuite\Gdpr\Model\HideCustomerData\AbstractAnonymizedAction[] $anonymizedActionsProviders */
        protected array $anonymizedActionsProviders = []
    ) {}

    public function canSeeCustomerData(): bool
    {
        return $this->canAccessCustomerData->execute();
    }

    public function shouldDataBeAnonymized(): bool
    {
        try {
            $areaCode = $this->state->getAreaCode();
        } catch (\Exception) {
            return false;
        }

        if ($areaCode !== \Magento\Framework\App\Area::AREA_ADMINHTML) {
            return false;
        }

        return $this->isAnonymizedAction(strtolower($this->request->getFullActionName()));
    }

    protected function isAnonymizedAction(string $action): bool
    {
        return in_array($action, $this->getAnonymizedActionsWithActionSuffixAliases(), true);
    }

    protected function getAnonymizedActionsWithActionSuffixAliases(): array
    {
        $anonymizedActions = array_map('strtolower', array_merge(...array_map(fn($actionsList) => array_values($actionsList->getAnonymizedActions()), array_values($this->anonymizedActionsProviders))));
        $actionSuffixAliases = array_map(fn($anonymizedAction) => sprintf('%saction', $anonymizedAction), $anonymizedActions);

        return array_merge($anonymizedActions, $actionSuffixAliases);
    }
}
