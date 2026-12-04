<?php

declare(strict_types=1);

namespace MageSuite\ExtendedRecaptcha\Test\Integration\Plugin\Magento\Quote\Model\Quote;

#[
    \Magento\TestFramework\Fixture\AppArea('webapi_rest'),
    \Magento\TestFramework\Fixture\DbIsolation(true),
    \Magento\TestFramework\Fixture\AppIsolation(true)
]
class ValidateRecaptchaBeforeAddProductTest extends \PHPUnit\Framework\TestCase
{
    protected const RECAPTCHA_TOKEN = 'recaptcha-token';
    protected const REPLACED_TYPES = [
        \Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface::class,
        \Magento\ReCaptchaValidationApi\Api\ValidatorInterface::class,
        \Magento\Authorization\Model\UserContextInterface::class,
    ];

    protected ?\Magento\TestFramework\ObjectManager $objectManager = null;
    protected ?\Magento\TestFramework\Fixture\DataFixtureStorage $fixtures = null;
    protected ?\PHPUnit\Framework\MockObject\MockObject $recaptchaValidator = null;
    protected ?\PHPUnit\Framework\MockObject\MockObject $userContext = null;

    protected function setUp(): void
    {
        $this->objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();
        $this->fixtures = \Magento\TestFramework\Fixture\DataFixtureStorageManager::getStorage();

        $isCaptchaEnabled = $this->createMock(\Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface::class);
        $isCaptchaEnabled->method('isCaptchaEnabledFor')->willReturn(true);
        $this->recaptchaValidator = $this->createMock(\Magento\ReCaptchaValidationApi\Api\ValidatorInterface::class);
        $this->userContext = $this->createMock(\Magento\Authorization\Model\UserContextInterface::class);
        $this->userContext->method('getUserType')->willReturn(\Magento\Authorization\Model\UserContextInterface::USER_TYPE_GUEST);

        $this->objectManager->removeSharedInstance(\MageSuite\ExtendedRecaptcha\Plugin\Magento\Quote\Model\Quote\ValidateRecaptchaBeforeAddProduct::class);
        $this->objectManager->removeSharedInstance(\MageSuite\ExtendedRecaptcha\Model\ValidateAddToCartRecaptcha::class);
        $this->objectManager->removeSharedInstance(\MageSuite\ExtendedRecaptcha\Model\IsCaptchaEnabledProduct::class);
        $this->replaceSharedInstance($isCaptchaEnabled, \Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface::class);
        $this->replaceSharedInstance($this->recaptchaValidator, \Magento\ReCaptchaValidationApi\Api\ValidatorInterface::class);
        $this->replaceSharedInstance($this->userContext, \Magento\Authorization\Model\UserContextInterface::class);
    }

    protected function tearDown(): void
    {
        foreach (self::REPLACED_TYPES as $type) {
            $this->objectManager->removeSharedInstance($this->getPreferredType($type));
        }

        $this->objectManager->removeSharedInstance(\MageSuite\ExtendedRecaptcha\Model\ValidateAddToCartRecaptcha::class);
        $this->objectManager->removeSharedInstance(\MageSuite\ExtendedRecaptcha\Model\IsCaptchaEnabledProduct::class);
    }

    #[
        \Magento\TestFramework\Fixture\Config('recaptcha_frontend/type_for/add_to_cart', 'invisible', 'website', 'base'),
        \Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, ['has_recaptcha' => 1], 'product')
    ]
    public function testProtectedProductIsRejectedWithoutRecaptchaToken(): void
    {
        $this->recaptchaValidator->expects($this->never())->method('isValid');

        $this->expectException(\Magento\Framework\Exception\LocalizedException::class);

        $this->createQuote()->addProduct($this->getFixtureProduct());
    }

    #[
        \Magento\TestFramework\Fixture\Config('recaptcha_frontend/type_for/add_to_cart', 'invisible', 'website', 'base'),
        \Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, ['has_recaptcha' => 1], 'product')
    ]
    public function testProtectedProductIsRejectedWithInvalidRecaptchaToken(): void
    {
        $this->sendRecaptchaToken();
        $this->recaptchaValidator->method('isValid')->willReturn($this->createValidationResult(['invalid-input-response']));

        $this->expectException(\Magento\Framework\Exception\LocalizedException::class);

        $this->createQuote()->addProduct($this->getFixtureProduct());
    }

    #[
        \Magento\TestFramework\Fixture\Config('recaptcha_frontend/type_for/add_to_cart', 'invisible', 'website', 'base'),
        \Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, ['has_recaptcha' => 1], 'product')
    ]
    public function testProtectedProductIsAddedWithValidRecaptchaToken(): void
    {
        $this->sendRecaptchaToken();
        $this->recaptchaValidator->expects($this->once())->method('isValid')->with(self::RECAPTCHA_TOKEN)->willReturn($this->createValidationResult([]));

        $quote = $this->createQuote();
        $quote->addProduct($this->getFixtureProduct());

        $this->assertCount(1, $quote->getAllItems());
    }

    #[
        \Magento\TestFramework\Fixture\Config('recaptcha_frontend/type_for/add_to_cart', 'invisible', 'website', 'base'),
        \Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, ['has_recaptcha' => 0], 'product')
    ]
    public function testUnprotectedProductIsAddedWithoutRecaptchaToken(): void
    {
        $this->recaptchaValidator->expects($this->never())->method('isValid');

        $quote = $this->createQuote();
        $quote->addProduct($this->getFixtureProduct());

        $this->assertCount(1, $quote->getAllItems());
    }

    #[
        \Magento\TestFramework\Fixture\Config('recaptcha_frontend/type_for/add_to_cart', 'invisible', 'website', 'base'),
        \Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, ['has_recaptcha' => 1], 'product')
    ]
    public function testIntegrationIsNotAskedForRecaptchaToken(): void
    {
        $this->userContext = $this->createMock(\Magento\Authorization\Model\UserContextInterface::class);
        $this->userContext->method('getUserType')->willReturn(\Magento\Authorization\Model\UserContextInterface::USER_TYPE_INTEGRATION);
        $this->replaceSharedInstance($this->userContext, \Magento\Authorization\Model\UserContextInterface::class);
        $this->recaptchaValidator->expects($this->never())->method('isValid');

        $quote = $this->createQuote();
        $quote->addProduct($this->getFixtureProduct());

        $this->assertCount(1, $quote->getAllItems());
    }

    protected function replaceSharedInstance(object $instance, string $type): void
    {
        $this->objectManager->addSharedInstance($instance, $this->getPreferredType($type));
    }

    protected function getPreferredType(string $type): string
    {
        return $this->objectManager->get(\Magento\Framework\ObjectManager\ConfigInterface::class)->getPreference($type);
    }

    protected function createQuote(): \Magento\Quote\Model\Quote
    {
        $quote = $this->objectManager->create(\Magento\Quote\Model\Quote::class);
        $quote->setStoreId(1);

        return $quote;
    }

    protected function getFixtureProduct(): \Magento\Catalog\Model\Product
    {
        $productRepository = $this->objectManager->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);

        return $productRepository->get($this->fixtures->get('product')->getSku(), false, 1, true);
    }

    protected function sendRecaptchaToken(): void
    {
        $request = $this->objectManager->get(\Magento\Framework\App\RequestInterface::class);
        $request->getHeaders()->addHeaderLine(\MageSuite\ExtendedRecaptcha\Model\ValidateAddToCartRecaptcha::RECAPTCHA_HEADER, self::RECAPTCHA_TOKEN);
    }

    protected function createValidationResult(array $errors): \Magento\Framework\Validation\ValidationResult
    {
        return $this->objectManager->create(\Magento\Framework\Validation\ValidationResult::class, ['errors' => $errors]);
    }
}
