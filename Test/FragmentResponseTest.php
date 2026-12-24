<?php
declare(strict_types=1);

namespace KramKit\Blog\Test;

use KramKit\Blog\Block\View;
use KramKit\Blog\Controller\Index\Strip;
use KramKit\Blog\Controller\Result\ArticleFragmentFactory;
use KramKit\Blog\Model\Library;
use KramKit\Blog\Model\Reader;
use KramKit\Blog\Model\Settings;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Http\Context;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\DB\Select;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\PageCache\Model\App\Response\HttpPlugin;
use PHPUnit\Framework\TestCase;

final class FragmentResponseTest extends TestCase
{
    private static ObjectManagerInterface $objects;

    public static function setUpBeforeClass(): void
    {
        self::$objects = Bootstrap::create(BP, $_SERVER)->getObjectManager();
    }

    public function testEmptyAndPopulatedFragmentsArePrivate(): void
    {
        $request = $this->createStub(Request::class);
        $request->method('getParam')->willReturnCallback(static fn($key, $default = null) =>
            ['title' => 'Articles', 'sku' => 'TRAIL-01'][$key] ?? $default);
        $settings = $this->createStub(Settings::class);
        $settings->method('enabled')->willReturn(false, true, true);
        $settings->method('flag')->willReturnMap([['product_posts', true]]);
        $select = $this->createStub(Select::class);
        $reader = $this->createStub(Reader::class);
        $reader->method('terms')->willReturn([]);
        $reader->method('visible')->willReturn($select);
        $library = $this->createStub(Library::class);
        $library->method('withSku')->willReturn($select);
        $library->method('search')->willReturn($select);
        $library->method('strip')->willReturn(
            ['items' => [], 'terms' => []],
            ['items' => [['id' => 1]], 'terms' => []]
        );
        $block = $this->createStub(View::class);
        $block->method('setTemplate')->willReturnSelf();
        $block->method('setData')->willReturnSelf();
        $block->method('fragmentHtml')->willReturn('<article>Example</article>');
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('createBlock')->willReturn($block);
        $controller = new Strip(
            $request,
            $reader,
            $library,
            $settings,
            $layout,
            self::$objects->get(ArticleFragmentFactory::class)
        );

        $this->assertPrivate($controller->execute(), ''); // Disabled storefront.
        $this->assertPrivate($controller->execute(), ''); // No matching articles.
        $this->assertPrivate($controller->execute(), '<article>Example</article>');
    }

    public function testStandaloneTemplatesRespectOutputAndThemeOverrides(): void
    {
        $template = dirname(__DIR__) . '/view/frontend/templates/strip.phtml';
        $config = $this->createStub(ScopeConfigInterface::class);
        $disabled = $events = false;
        $config->method('isSetFlag')->willReturnCallback(
            static function (string $path, string $scope) use (&$disabled, &$events): bool {
                self::assertSame('store', $scope);
                return match ($path) {
                    'advanced/modules_disable_output/KramKit_Blog' => $disabled,
                    'kramkit_blog/reading/fast_fragments' => !$events
                };
            }
        );
        $block = $this->createPartialMock(View::class, ['getTemplateFile', 'toHtml', 'fetchView']);
        (new \ReflectionProperty(View::class, '_scopeConfig'))->setValue($block, $config);
        $block->expects(self::exactly(2))->method('getTemplateFile')
            ->willReturn($template, '/theme/KramKit_Blog/templates/strip.phtml');
        $block->expects(self::once())->method('fetchView')->with($template)->willReturn('standalone');
        $block->expects(self::exactly(2))->method('toHtml')->willReturn('events');
        self::assertSame('standalone', $block->fragmentHtml());
        $events = true;
        self::assertSame('events', $block->fragmentHtml());
        $events = false;
        self::assertSame('events', $block->fragmentHtml());
        $disabled = true;
        self::assertSame('', $block->fragmentHtml());
    }

    public function testUnrelatedRawResponseKeepsVaryProcessing(): void
    {
        $response = $this->response(true);
        self::$objects->get(RawFactory::class)->create()->setContents('ordinary')->renderResult($response);
        self::assertNull($response->getMetadata('NotCacheable'));
        $this->pageCache()->beforeSendResponse($response);
    }

    private function assertPrivate(Raw $result, string $content): void
    {
        $response = $this->response(false);
        $response->setHeader('Cache-Control', 'public, s-maxage=600', true);
        $result->renderResult($response);
        self::assertTrue($response->getMetadata('NotCacheable'));
        $this->pageCache()->beforeSendResponse($response);
        $directives = array_map('trim', explode(',', $response->getHeader('Cache-Control')->getFieldValue()));
        self::assertEqualsCanonicalizing(['private', 'no-store', 'max-age=0'], $directives);
        self::assertSame('text/html; charset=UTF-8', $response->getHeader('Content-Type')->getFieldValue());
        self::assertSame('noindex', $response->getHeader('X-Robots-Tag')->getFieldValue());
        self::assertSame('articles', $response->getHeader('X-KramKit-Content')->getFieldValue());
        self::assertSame($content, $response->getContent());
    }

    private function response(bool $expectVary): Http
    {
        $response = $this->getMockBuilder(Http::class)->disableOriginalConstructor()
            ->onlyMethods(['headersSent', 'sendVary', 'setNoCacheHeaders'])->getMock();
        $response->method('headersSent')->willReturn(false);
        $response->expects($expectVary ? self::once() : self::never())->method('setNoCacheHeaders');
        $response->expects($expectVary ? self::once() : self::never())->method('sendVary');
        return $response;
    }

    private function pageCache(): HttpPlugin
    {
        $request = $this->createStub(Request::class);
        $request->method('get')->willReturn('existing-store-context');
        $context = $this->createStub(Context::class);
        $context->method('getVaryString')->willReturn(null);
        return new HttpPlugin($context, $request);
    }
}
