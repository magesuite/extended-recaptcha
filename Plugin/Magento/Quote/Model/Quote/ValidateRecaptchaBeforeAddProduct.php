<?php

declare(strict_types=1);

namespace MageSuite\ExtendedRecaptcha\Plugin\Magento\Quote\Model\Quote;

class ValidateRecaptchaBeforeAddProduct
{
    public function __construct(
        protected \MageSuite\ExtendedRecaptcha\Model\ValidateAddToCartRecaptcha $validateAddToCartRecaptcha
    ) {}

    public function beforeAddProduct(\Magento\Quote\Model\Quote $subject, \Magento\Catalog\Model\Product $product, mixed $request = null, mixed $processMode = null): ?array
    {
        $this->validateAddToCartRecaptcha->execute($product);

        return null;
    }
}
