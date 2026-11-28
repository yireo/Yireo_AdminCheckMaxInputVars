<?php

declare(strict_types=1);

namespace Yireo\AdminCheckMaxInputVars\Test\Unit\Plugin;

use Magento\Backend\App\Request\BackendValidator;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseInterface;
use PHPUnit\Framework\TestCase;
use Yireo\AdminCheckMaxInputVars\Plugin\BackendValidatorPlugin;
use Yireo\AdminCheckMaxInputVars\Validator\RequestValidator;

class BackendValidatorPluginTest extends TestCase
{
    public function testAfterValidateDelegatesToRequestValidator(): void
    {
        $request = $this->createMock(RequestInterface::class);
        $action = $this->createMock(ActionInterface::class);

        $requestValidator = $this->createMock(RequestValidator::class);
        $requestValidator->expects($this->once())->method('validate')->with($request, $action);

        (new BackendValidatorPlugin($requestValidator))
            ->afterValidate($this->createMock(BackendValidator::class), null, $request, $action);
    }

    public function testAfterValidatePassesInvalidRequestException(): void
    {
        $exception = new InvalidRequestException($this->createMock(ResponseInterface::class));
        $requestValidator = $this->createMock(RequestValidator::class);
        $requestValidator->method('validate')->willThrowException($exception);

        try {
            (new BackendValidatorPlugin($requestValidator))->afterValidate(
                $this->createMock(BackendValidator::class),
                null,
                $this->createMock(RequestInterface::class),
                $this->createMock(ActionInterface::class)
            );
        } catch (InvalidRequestException $caughtException) {
            $this->assertSame($exception, $caughtException);
            return;
        }

        $this->fail('Expected InvalidRequestException');
    }
}
