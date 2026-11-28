<?php

declare(strict_types=1);

namespace Yireo\AdminCheckMaxInputVars\Test\Integration\Controller;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\TestFramework\Bootstrap as TestBootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Model\User;
use Magento\User\Model\UserFactory;

/**
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class AdminPostLimitTest extends AbstractBackendController
{
    private const SAVE_URI = 'backend/admin/system_account/save';

    private const MAX_INPUT_VARS_MESSAGE = 'Increase the PHP value "max_input_vars"';

    private const MAX_INPUT_NESTING_LEVEL_MESSAGE = 'Increase the PHP value "max_input_nesting_level"';

    protected function setUp(): void
    {
        $this->resource = 'Magento_Backend::myaccount';
        $this->uri = 'backend/admin/system_account/index';
        $this->httpMethod = 'GET';
        parent::setUp();
    }

    public function testPostWithinLimitsIsDispatched(): void
    {
        $this->postAccount(['firstname' => 'Within Limits']);

        $this->assertRedirect();
        $this->assertSessionMessages($this->isEmpty(), MessageInterface::TYPE_ERROR);
        $this->assertSame('Within Limits', $this->loadCurrentUser()->getFirstName());
    }

    public function testPostReachingMaxInputVarsIsBlocked(): void
    {
        $this->postAccount(['firstname' => 'Too Many Vars', 'extra' => $this->getTooManyVars()]);

        $this->assertRedirect();
        $this->assertSessionMessages(
            $this->containsEqual($this->getMaxInputVarsMessage()),
            MessageInterface::TYPE_ERROR
        );
        $this->assertNotSame('Too Many Vars', $this->loadCurrentUser()->getFirstName());
    }

    public function testAjaxPostReachingMaxInputVarsReturnsJsonError(): void
    {
        $this->postAccount(['firstname' => 'Too Many Vars', 'isAjax' => 'true', 'extra' => $this->getTooManyVars()]);

        $data = $this->_objectManager->get(Json::class)->unserialize((string)$this->getHttpResponse()->getBody());
        $this->assertTrue($data['error']);
        $this->assertStringContainsString(self::MAX_INPUT_VARS_MESSAGE, $data['message']);
        $this->assertNotSame('Too Many Vars', $this->loadCurrentUser()->getFirstName());
        $this->assertSessionMessages(
            $this->containsEqual($this->getMaxInputVarsMessage()),
            MessageInterface::TYPE_ERROR
        );
    }

    public function testPostReachingMaxInputNestingLevelIsBlocked(): void
    {
        $maxInputNestingLevel = (int)ini_get('max_input_nesting_level');
        if ($maxInputNestingLevel < 1) {
            $this->markTestSkipped('PHP setting "max_input_nesting_level" is not limited');
        }

        $nested = 'value';
        for ($level = 0; $level < $maxInputNestingLevel; $level++) {
            $nested = ['nested' => $nested];
        }

        $this->postAccount(['firstname' => 'Too Deep', 'extra' => $nested]);

        $this->assertRedirect();
        $this->assertSessionMessages(
            $this->containsEqual(htmlspecialchars(
                self::MAX_INPUT_NESTING_LEVEL_MESSAGE . '. Current value ' . $maxInputNestingLevel . ' is too low.'
            )),
            MessageInterface::TYPE_ERROR
        );
        $this->assertNotSame('Too Deep', $this->loadCurrentUser()->getFirstName());
    }

    public function testInvalidFormKeyIsRejectedBeforeInputLimits(): void
    {
        $this->postAccount([
            'firstname' => 'Invalid Form Key',
            'form_key' => 'invalid',
            'extra' => $this->getTooManyVars(),
        ]);

        $this->assertRedirect();
        $this->assertSessionMessages(
            $this->logicalNot($this->containsEqual($this->getMaxInputVarsMessage())),
            MessageInterface::TYPE_ERROR
        );
        $this->assertNotSame('Invalid Form Key', $this->loadCurrentUser()->getFirstName());
    }

    public function testGetRequestIsNotChecked(): void
    {
        $this->getHttpRequest()->setMethod('GET')->setParams($this->getTooManyVars());
        $this->dispatch($this->uri);

        $this->assertSame(200, $this->getHttpResponse()->getHttpResponseCode());
        $this->assertSessionMessages($this->isEmpty(), MessageInterface::TYPE_ERROR);
    }

    private function postAccount(array $post): void
    {
        $user = $this->loadCurrentUser();
        $this->getHttpRequest()->setMethod('POST')->setPostValue(array_merge([
            'username' => $user->getUserName(),
            'firstname' => $user->getFirstName(),
            'lastname' => $user->getLastName(),
            'email' => $user->getEmail(),
            'password' => '',
            'password_confirmation' => '',
            'current_password' => TestBootstrap::ADMIN_PASSWORD,
        ], $post));

        $this->dispatch(self::SAVE_URI);
    }

    private function getHttpRequest(): HttpRequest
    {
        $request = $this->getRequest();
        $this->assertInstanceOf(HttpRequest::class, $request);

        return $request;
    }

    private function getHttpResponse(): HttpResponse
    {
        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);

        return $response;
    }

    private function loadCurrentUser(): User
    {
        $user = $this->_objectManager->create(UserFactory::class)->create();
        $user->loadByUsername(TestBootstrap::ADMIN_NAME);

        return $user;
    }

    private function getMaxInputVars(): int
    {
        $maxInputVars = (int)ini_get('max_input_vars');
        if ($maxInputVars < 1) {
            $this->markTestSkipped('PHP setting "max_input_vars" is not limited');
        }

        return $maxInputVars;
    }

    private function getMaxInputVarsMessage(): string
    {
        return htmlspecialchars(
            self::MAX_INPUT_VARS_MESSAGE . '. Current value ' . $this->getMaxInputVars() . ' is too low.'
        );
    }

    private function getTooManyVars(): array
    {
        return array_fill(0, $this->getMaxInputVars(), 'value');
    }
}
