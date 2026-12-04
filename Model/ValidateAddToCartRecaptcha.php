<?php

declare(strict_types=1);

namespace MageSuite\ExtendedRecaptcha\Model;

class ValidateAddToCartRecaptcha implements \Magento\Framework\ObjectManager\ResetAfterRequestInterface
{
    public const RECAPTCHA_KEY = 'add_to_cart';
    public const RECAPTCHA_HEADER = 'X-ReCaptcha';

    protected const PROTECTED_USER_TYPES = [
        \Magento\Authorization\Model\UserContextInterface::USER_TYPE_GUEST,
        \Magento\Authorization\Model\UserContextInterface::USER_TYPE_CUSTOMER,
    ];

    protected array $validTokens = [];

    public function __construct(
        protected \MageSuite\ExtendedRecaptcha\Model\IsCaptchaEnabledProduct $isCaptchaEnabledProduct,
        protected \Magento\Authorization\Model\UserContextInterface $userContext,
        protected \Magento\Framework\App\RequestInterface $request,
        protected \Magento\ReCaptchaUi\Model\ValidationConfigResolverInterface $validationConfigResolver,
        protected \Magento\ReCaptchaValidationApi\Api\ValidatorInterface $recaptchaValidator
    ) {}

    public function execute(\Magento\Catalog\Api\Data\ProductInterface $product): void
    {
        if (!$this->isProtectedUser() || !$this->isCaptchaEnabledProduct->isCaptchaEnabledFor($product)) {
            return;
        }

        $validationConfig = $this->validationConfigResolver->get(self::RECAPTCHA_KEY);

        if ($this->isTokenValid($validationConfig)) {
            return;
        }

        throw new \Magento\Framework\Exception\LocalizedException(__($validationConfig->getValidationFailureMessage()));
    }

    protected function isProtectedUser(): bool
    {
        $userType = $this->userContext->getUserType();

        return $userType === null || in_array((int)$userType, self::PROTECTED_USER_TYPES, true);
    }

    protected function isTokenValid(\Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigInterface $validationConfig): bool
    {
        $token = (string)$this->request->getHeader(self::RECAPTCHA_HEADER);

        if ($token === '') {
            return false;
        }

        if (isset($this->validTokens[$token])) {
            return true;
        }

        if (!$this->recaptchaValidator->isValid($token, $validationConfig)->isValid()) {
            return false;
        }

        $this->validTokens[$token] = true;

        return true;
    }

    public function _resetState(): void
    {
        $this->validTokens = [];
    }
}
