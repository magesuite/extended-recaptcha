# MageSuite_ExtendedRecaptcha

## Overview

- Module: `MageSuite_ExtendedRecaptcha`
- Namespace: `MageSuite\ExtendedRecaptcha`
- Package: `creativestyle/magesuite-extended-recaptcha`
- GitLab repo: `magesuite/extended-recaptcha`
- Project: reusable MageSuite module
- Depends on:
  - `Magento_ReCaptchaFrontendUi`, `Magento_ReCaptchaContact`, `Magento_ReCaptchaCustomer`, `Magento_ReCaptchaSendFriend`, `Magento_ReCaptchaReview`, `Magento_ReCaptchaUser`: blocks named `recaptcha` whose template is replaced, the `recaptcha_frontend` config section, `Magento_ReCaptchaFrontendUi/js/reCaptcha`
  - `Magento_ReCaptchaUi`, `Magento_ReCaptchaValidationApi`, `Magento_ReCaptchaAdminUi`, `Magento_ReCaptchaNewsletter`, `Magento_Authorization` (not declared): validation, config resolvers, type source model, the `recaptcha-newsletter` block, user context
  - `Magento_Catalog`, `Magento_Quote`: product attribute, add-to-cart plugin
  - theme-creativeshop (frontend): fires `ajax:addToCart` after an AJAX add to cart (`src/components/addtocart/addtocart.ts`); `cs-google-recaptcha*` styles
- Admin config: Stores > Configuration > Security > Google reCAPTCHA Storefront, group `type_for` (fields added to Magento's section)
- Config reader: `Helper/Configuration.php`
- Docs: Confluence page linked in `README.md`

## Summary

Extends Magento's Google reCAPTCHA with an "Add To Cart" captcha: per product (`has_recaptcha` attribute) or for all products, validated on the storefront add-to-cart controller and, through the `X-ReCaptcha` header, on REST, SOAP and GraphQL add-to-cart calls. Replaces the storefront reCAPTCHA template on contact, customer, send-to-friend and newsletter forms with a MageSuite version that can show a custom text note instead of the invisible-reCAPTCHA badge. Resets all captchas after an AJAX add to cart so the next add gets a fresh token.

## Features

### 1. Add-to-cart captcha on the storefront

- Entry: `etc/frontend/events.xml`, `controller_action_predispatch_checkout_cart_add` → `Observer/AddToCartFormRecaptchaValidation.php`; widget: `view/frontend/layout/catalog_product_view.xml`, `Block/Product/View/ReCaptcha.php` in `product.info.form.content` and `product.info.options.wrapper.bottom`, `ifconfig="recaptcha_frontend/type_for/add_to_cart"`
- Config: `recaptcha_frontend/type_for/add_to_cart` (captcha type, website scope, empty = off), `recaptcha_frontend/type_for/add_to_cart_protection_mode` (`product_attribute` | `global`, default scope only)
- DB: product EAV attribute `has_recaptcha` (int, boolean, global, group General; `Setup/Patch/Data/AddProductAttribute.php`)
- Logic:
  - `Model/IsCaptchaEnabledProduct.php`: off when the `add_to_cart` captcha key is off; `global` = every product; otherwise the product's `has_recaptcha` (raw value at store 0 when only an ID is given)
  - the observer runs Magento's `RequestHandlerInterface` for key `add_to_cart`, failure redirects to `checkout/cart/index`
  - the block renders only on product pages whose product needs the captcha
- Gotchas:
  - `etc/config.xml` sets `recaptcha_frontend/type_for/add_to_cart_mode`, a path nothing reads; the real field `add_to_cart_protection_mode` has no default, which behaves like `product_attribute`
  - the admin comment says to use `global` only under attack

### 2. Add-to-cart captcha for API calls (MGS-5897)

- Why: a private security report (CWE-799) showed the product captcha could be bypassed by adding to cart through REST, SOAP or GraphQL
- Entry: `Plugin/Magento/Quote/Model/Quote/ValidateRecaptchaBeforeAddProduct.php`, `beforeAddProduct` on `Magento\Quote\Model\Quote`, sortOrder 10, registered in `etc/webapi_rest/di.xml`, `etc/webapi_soap/di.xml`, `etc/graphql/di.xml` (not frontend, not adminhtml)
- Logic:
  - `Model/ValidateAddToCartRecaptcha.php`: only guest and customer user types (or none); integrations and admins pass
  - token from request header `X-ReCaptcha`, validated with Magento's `ValidatorInterface` and the `add_to_cart` validation config; missing or invalid token throws `LocalizedException`
  - valid tokens are cached per request, so one token covers several products in one call; reset through `ResetAfterRequestInterface`
- Gotchas:
  - applies to every `Quote::addProduct()` in these areas, not only the add-to-cart endpoints
  - `has_recaptcha` is read from the product passed to `addProduct()`; it must be loaded with that attribute, otherwise the product counts as unprotected

### 3. Template and custom note

- Entry: layouts `contact_index_index`, `customer_account_create`, `customer_account_edit`, `customer_account_forgotpassword`, `customer_account_login`, `sendfriend_product_send` set block `recaptcha` to `recaptcha.phtml` with `ViewModel/ReCaptcha.php`; `default.xml` sets `recaptcha-newsletter` to `recaptcha_newsletter.phtml`
- Config: `recaptcha_frontend/type_for/custom_note_enabled` (default `0`), `custom_note_text`; store scope
- Logic:
  - the note replaces the badge only for invisible types: every type except `recaptcha` (the v2 checkbox)
  - the newsletter widget is moved by JS into the element given by layout argument `recaptcha_append_to` (default `#newsletter-validate-detail`), wrapper class from `recaptcha_name` (NKD-3586)
- Gotchas:
  - the note text is printed unescaped (HTML allowed by design)
  - `magesuite-success-page-registration` uses `MageSuite_ExtendedRecaptcha::recaptcha.phtml` and this view model on the checkout success page
  - deferred loading of the reCAPTCHA script was removed on purpose (P2G-2077: account creation failed); do not reintroduce it

### 4. Captcha reset after AJAX add to cart

- Entry: `view/frontend/requirejs-config.js`, mixin `web/js/reCaptcha-mixin.js` on `Magento_ReCaptchaFrontendUi/js/reCaptcha`
- Logic:
  - on `ajax:addToCart` calls `grecaptcha.reset()` for every registered captcha and clears the token fields, since a token is valid only once

## Known inaccuracies

- `etc/changelog.xml`: 2.3.0 (NKD-3586) is typed `FIX` although it adds a feature; MGS-5897 (API validation) has no entry
- `etc/config.xml` default path `add_to_cart_mode` does not match the field `add_to_cart_protection_mode`

## Tests

- `Test/Integration/Plugin/Magento/Quote/Model/Quote/ValidateRecaptchaBeforeAddProductTest.php` (area `webapi_rest`): protected product without token, with invalid token, with valid token; unprotected product; integration user not asked
- `vendor/bin/phing tests:integration -Dfolder=vendor/creativestyle/magesuite-extended-recaptcha/Test/Integration/` (run as in `mgs-cli`)
- Not covered: storefront observer, `global` protection mode, templates and JS mixin
