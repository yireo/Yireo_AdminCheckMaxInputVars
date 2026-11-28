<?php

declare(strict_types=1);

namespace Yireo\AdminCheckMaxInputVars\Test\Unit\Validator;

use Laminas\Stdlib\Parameters;
use Magento\Backend\Model\Auth;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\AdminCheckMaxInputVars\Validator\RequestValidator;
use Yireo\AdminCheckMaxInputVars\Validator\Validator;

class RequestValidatorTest extends TestCase
{
    private const REFERER_URL = 'https://example.test/admin/';

    private const TOO_MANY_VARS = ['a' => 1, 'b' => 2, 'c' => 3];

    private const TOO_DEEP = ['a' => ['b' => ['c' => 1]]];

    private const TOO_MANY_VARS_AND_TOO_DEEP = ['a' => ['b' => ['c' => 1]], 'd' => 2, 'e' => 3];

    private Auth&MockObject $auth;

    private Json&MockObject $json;

    private JsonFactory&MockObject $jsonFactory;

    private Redirect&MockObject $redirectResult;

    private RedirectFactory&MockObject $redirectFactory;

    protected function setUp(): void
    {
        $this->json = $this->createMock(Json::class);
        $this->json->method('setData')->willReturnSelf();
        $this->jsonFactory = $this->createMock(JsonFactory::class);
        $this->jsonFactory->method('create')->willReturn($this->json);

        $this->redirectResult = $this->createMock(Redirect::class);
        $this->redirectResult->method('setUrl')->willReturnSelf();
        $this->redirectFactory = $this->createMock(RedirectFactory::class);
        $this->redirectFactory->method('create')->willReturn($this->redirectResult);

        $this->auth = $this->createMock(Auth::class);
    }

    public function testSkipsNonHttpRequest(): void
    {
        $this->auth->expects($this->never())->method('isLoggedIn');
        $this->getRequestValidator()->validate(
            $this->createMock(RequestInterface::class),
            $this->createMock(ActionInterface::class)
        );
    }

    public function testSkipsGetRequest(): void
    {
        $this->auth->expects($this->never())->method('isLoggedIn');
        $this->getRequestValidator()->validate(
            $this->getRequest(self::TOO_MANY_VARS, false),
            $this->createMock(ActionInterface::class)
        );
    }

    public function testSkipsWhenNotLoggedIn(): void
    {
        $this->auth->method('isLoggedIn')->willReturn(false);
        $this->jsonFactory->expects($this->never())->method('create');
        $this->redirectFactory->expects($this->never())->method('create');

        $this->getRequestValidator()->validate(
            $this->getRequest(self::TOO_MANY_VARS),
            $this->createMock(ActionInterface::class)
        );
    }

    public function testPassesWithinLimits(): void
    {
        $this->auth->method('isLoggedIn')->willReturn(true);
        $this->jsonFactory->expects($this->never())->method('create');
        $this->redirectFactory->expects($this->never())->method('create');

        $this->getRequestValidator()->validate(
            $this->getRequest(['a' => 1]),
            $this->createMock(ActionInterface::class)
        );
    }

    public function testAjaxRequestReturnsJsonError(): void
    {
        $this->auth->method('isLoggedIn')->willReturn(true);
        $this->json->expects($this->once())->method('setData')->with([
            'error' => true,
            'message' => 'Increase the PHP value "max_input_vars". Current value 3 is too low.',
        ]);
        $this->redirectFactory->expects($this->never())->method('create');

        $exception = $this->getInvalidRequestException(self::TOO_MANY_VARS, true);
        $this->assertSame($this->json, $exception->getReplaceResult());
        $this->assertCount(1, $exception->getMessages());
    }

    public function testAjaxRequestJoinsAllMessages(): void
    {
        $this->auth->method('isLoggedIn')->willReturn(true);
        $this->json->expects($this->once())->method('setData')->with([
            'error' => true,
            'message' => 'Increase the PHP value "max_input_vars". Current value 3 is too low., '
                . 'Increase the PHP value "max_input_nesting_level". Current value 2 is too low.',
        ]);

        $this->getInvalidRequestException(self::TOO_MANY_VARS_AND_TOO_DEEP, true);
    }

    public function testRegularRequestIsRedirectedToReferer(): void
    {
        $this->auth->method('isLoggedIn')->willReturn(true);
        $this->redirectResult->expects($this->once())->method('setUrl')->with(self::REFERER_URL);
        $this->jsonFactory->expects($this->never())->method('create');

        $exception = $this->getInvalidRequestException(self::TOO_MANY_VARS);
        $this->assertSame($this->redirectResult, $exception->getReplaceResult());
        $this->assertCount(1, $exception->getMessages());
        $this->assertStringContainsString('"max_input_vars"', (string)$exception->getMessages()[0]);
    }

    public function testRegularRequestIsBlockedWhenNestedTooDeep(): void
    {
        $this->auth->method('isLoggedIn')->willReturn(true);

        $exception = $this->getInvalidRequestException(self::TOO_DEEP);
        $this->assertCount(1, $exception->getMessages());
        $this->assertStringContainsString('"max_input_nesting_level"', (string)$exception->getMessages()[0]);
    }

    public function testAllFailingChecksAreReported(): void
    {
        $this->auth->method('isLoggedIn')->willReturn(true);

        $messages = $this->getInvalidRequestException(self::TOO_MANY_VARS_AND_TOO_DEEP)->getMessages();
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('"max_input_vars"', (string)$messages[0]);
        $this->assertStringContainsString('"max_input_nesting_level"', (string)$messages[1]);
    }

    #[DataProvider('getActionNames')]
    public function testActionNameDoesNotMatter(string $actionName): void
    {
        $this->auth->method('isLoggedIn')->willReturn(true);

        $exception = $this->getInvalidRequestException(self::TOO_MANY_VARS, false, $actionName);
        $this->assertSame($this->redirectResult, $exception->getReplaceResult());
    }

    public static function getActionNames(): array
    {
        return [['save'], ['saverole'], ['massDelete']];
    }

    private function getInvalidRequestException(
        array $post,
        bool $isAjax = false,
        string $actionName = 'save'
    ): InvalidRequestException {
        try {
            $this->getRequestValidator()->validate(
                $this->getRequest($post, true, $isAjax, $actionName),
                $this->createMock(ActionInterface::class)
            );
        } catch (InvalidRequestException $exception) {
            return $exception;
        }

        $this->fail('Expected InvalidRequestException');
    }

    private function getRequestValidator(): RequestValidator
    {
        $validator = new class extends Validator {
            protected function getMaxInputVars(): int
            {
                return 3;
            }

            protected function getMaxInputNestingLevel(): int
            {
                return 2;
            }
        };

        $redirect = $this->createMock(RedirectInterface::class);
        $redirect->method('getRefererUrl')->willReturn(self::REFERER_URL);

        return new RequestValidator($validator, $this->jsonFactory, $this->redirectFactory, $redirect, $this->auth);
    }

    private function getRequest(
        array $post,
        bool $isPost = true,
        bool $isAjax = false,
        string $actionName = 'save'
    ): HttpRequest {
        $request = $this->createMock(HttpRequest::class);
        $request->method('getPost')->willReturn(new Parameters($post));
        $request->method('isPost')->willReturn($isPost);
        $request->method('isAjax')->willReturn($isAjax);
        $request->method('getActionName')->willReturn($actionName);

        return $request;
    }
}
