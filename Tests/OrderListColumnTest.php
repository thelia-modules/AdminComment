<?php

declare(strict_types=1);

namespace AdminComment\Tests;

use AdminComment\AdminComment as AdminCommentModule;
use AdminComment\Hook\BackHook;
use AdminComment\Model\AdminComment;
use Thelia\Core\Event\Hook\HookRenderEvent;
use Thelia\Core\Form\TheliaFormFactory;
use Thelia\Core\Translation\Translator;
use Thelia\Model\Admin;
use Thelia\Model\Order;
use Thelia\Test\FixtureFactory;
use Thelia\Test\IntegrationTestCase;

/**
 * The column the module adds to the order list: its header, and on each row the number of comments of
 * the order with the comments themselves on hover, the most recent first.
 *
 * Runs on a disposable database (`php bin/test-prepare`): its name ends with `_test`, or is the `test`,
 * `test_2`… of the Thelia monorepo. Each test is rolled back.
 */
final class OrderListColumnTest extends IntegrationTestCase
{
    private FixtureFactory $fixtures;

    protected function setUp(): void
    {
        $databaseName = $_SERVER['DATABASE_NAME'] ?? getenv('DATABASE_NAME');
        if (!\is_string($databaseName) || 1 !== preg_match('/(?:_test|^test(?:_\d+)?)$/', $databaseName)) {
            self::fail(\sprintf('Refusing to run on the database "%s": use a *_test database (or test, test_2… of the Thelia monorepo).', (string) $databaseName));
        }

        parent::setUp();

        $this->fixtures = $this->createFixtureFactory();
    }

    public function testTheHeaderIsAHeaderCell(): void
    {
        $event = new HookRenderEvent('orders.table-header');

        $this->hook()->onListHeader($event);

        self::assertMatchesRegularExpression('#^<th scope="col" class="text-center">[^<]+</th>$#', $event->dump());
    }

    public function testTheTwigListGivesTheOrderAsRowIdAndTheCellCountsItsComments(): void
    {
        $order = $this->fixtures->order();
        $author = $this->fixtures->admin(['firstname' => 'Claire', 'lastname' => 'Dupont']);
        $this->comment($order, $author, 'Called the customer', '2026-12-01 09:00:00');
        $this->comment($order, $author, 'Parcel sent again', '2026-12-02 10:00:00');
        $this->comment($this->fixtures->order(), $author, 'Another order', '2026-12-03 10:00:00');

        $cell = $this->row(['row_id' => $order->getId()]);

        self::assertStringStartsWith('<td class="text-center"><span class="badge admin-comment-count" style="background-color: var(--admin-comment-count-bg, var(--bs-orange)); color: var(--admin-comment-count-color, #000)"', $cell, 'An orange badge, black text for contrast.');
        self::assertSame('2', $this->badgeText($cell));
        self::assertSame(
            '[C. Dupont, '.$this->date('2026-12-02 10:00:00').'] Parcel sent again'."\n".'[C. Dupont, '.$this->date('2026-12-01 09:00:00').'] Called the customer',
            $this->tooltip($cell),
            'The most recent comment comes first, with its author, date and time.'
        );
        self::assertSame([$this->date('2026-12-02 10:00:00'), $this->date('2026-12-01 09:00:00')], $this->dates($cell), 'Each block gives the date and time of its comment.');
        self::assertSame(
            [[null, 'C. Dupont', 'Parcel sent again'], ['border-top border-secondary mt-2 pt-2', 'C. Dupont', 'Called the customer']],
            $this->blocks($cell),
            'The tooltip shows one block per comment, a rule above every block but the first.'
        );
    }

    public function testACommentOfSeveralParagraphsStaysInItsOwnBlock(): void
    {
        $order = $this->fixtures->order();
        $author = $this->fixtures->admin(['firstname' => 'Claire', 'lastname' => 'Dupont']);
        $this->comment($order, $author, "Hello,\n\nCould you ship it on Monday?\n\nRegards", '2026-12-01 09:00:00');
        $this->comment($order, $author, 'Shipped', '2026-12-02 09:00:00');

        self::assertSame(
            [[null, 'C. Dupont', 'Shipped'], ['border-top border-secondary mt-2 pt-2', 'C. Dupont', "Hello,\n\nCould you ship it on Monday?\n\nRegards"]],
            $this->blocks($this->row(['row_id' => $order->getId()]))
        );
    }

    public function testTheTooltipShowsTheMostRecentCommentsCutAndSaysHowManyOlderOnesThereAre(): void
    {
        $order = $this->fixtures->order();
        $author = $this->fixtures->admin(['firstname' => 'Claire', 'lastname' => 'Dupont']);
        for ($day = 1; $day <= BackHook::TOOLTIP_COMMENTS + 2; ++$day) {
            $this->comment($order, $author, 'Comment of day '.$day, \sprintf('2026-12-%02d 09:00:00', $day));
        }
        $this->comment($order, $author, str_repeat('a', BackHook::TOOLTIP_COMMENT_LENGTH + 100), '2026-12-20 09:00:00');

        $cell = $this->row(['row_id' => $order->getId()]);
        $blocks = $this->blocks($cell);

        self::assertSame((string) (BackHook::TOOLTIP_COMMENTS + 3), $this->badgeText($cell), 'The badge still counts every comment.');
        self::assertCount(BackHook::TOOLTIP_COMMENTS + 1, $blocks, 'The most recent comments, then the notice.');
        self::assertSame(str_repeat('a', BackHook::TOOLTIP_COMMENT_LENGTH).'…', $blocks[0][2], 'A long comment is cut.');
        self::assertSame('Comment of day 7', $blocks[1][2]);
        self::assertSame('Comment of day 4', $blocks[BackHook::TOOLTIP_COMMENTS - 1][2]);
        self::assertSame('border-top border-secondary mt-2 pt-2 fst-italic', $blocks[BackHook::TOOLTIP_COMMENTS][0]);
        self::assertStringContainsString('3', $blocks[BackHook::TOOLTIP_COMMENTS][2], 'The notice gives the number of older comments.');
        self::assertStringEndsWith($blocks[BackHook::TOOLTIP_COMMENTS][2], $this->tooltip($cell), 'The plain-text title ends with the same notice.');
    }

    public function testTheSmartyListGivesTheOrderAsOrderId(): void
    {
        $order = $this->fixtures->order();
        $this->comment($order, $this->fixtures->admin(), 'Checked', '2026-12-01 09:00:00');

        self::assertSame('1', $this->badgeText($this->row(['order_id' => $order->getId(), 'row_id' => 0])));
    }

    public function testAnOrderWithoutCommentHasAnEmptyCell(): void
    {
        self::assertSame('<td class="text-center"></td>', $this->row(['row_id' => $this->fixtures->order()->getId()]));
        self::assertSame('<td class="text-center"></td>', $this->row([]), 'A row without order still keeps the columns aligned.');
    }

    public function testACommentWhoseAuthorIsGoneIsListedWithoutAuthorAndAnEmptyOneIsCountedOnly(): void
    {
        $order = $this->fixtures->order();
        $this->comment($order, null, 'Written by a deleted administrator', '2026-12-01 09:00:00');
        $this->comment($order, $this->fixtures->admin(), '  ', '2026-12-02 09:00:00');

        $cell = $this->row(['row_id' => $order->getId()]);

        self::assertSame('2', $this->badgeText($cell));
        self::assertSame('['.$this->date('2026-12-01 09:00:00').'] Written by a deleted administrator', $this->tooltip($cell));
        self::assertSame([$this->date('2026-12-01 09:00:00')], $this->dates($cell));
        self::assertSame([[null, null, 'Written by a deleted administrator']], $this->blocks($cell));
    }

    public function testOnlyEmptyCommentsGiveABadgeWithoutTooltip(): void
    {
        $order = $this->fixtures->order();
        $this->comment($order, $this->fixtures->admin(), '', '2026-12-01 09:00:00');

        $cell = $this->row(['row_id' => $order->getId()]);

        self::assertSame('1', $this->badgeText($cell));
        self::assertStringNotContainsString('data-bs-toggle', $cell);
    }

    public function testTheCommentsAndTheAuthorAreEscaped(): void
    {
        $order = $this->fixtures->order();
        $author = $this->fixtures->admin(['firstname' => '<b>Eve', 'lastname' => '"><img src=x onerror=alert(1)>']);
        $this->comment($order, $author, '<script>alert("x")</script> & co', '2026-12-01 09:00:00');

        $cell = $this->row(['row_id' => $order->getId()]);

        self::assertStringNotContainsString('<script', $cell);
        self::assertStringNotContainsString('<img', $cell);
        self::assertStringNotContainsString('<b>', $cell);
        self::assertSame('[<. "><img src=x onerror=alert(1)>, '.$this->date('2026-12-01 09:00:00').'] <script>alert("x")</script> & co', $this->tooltip($cell));
        self::assertSame([[null, '<. "><img src=x onerror=alert(1)>', '<script>alert("x")</script> & co']], $this->blocks($cell), 'The texts of the HTML tooltip are text, not markup.');
    }

    public function testTheTableHasAnIndexOnTheElementAndAddingItAgainChangesNothing(): void
    {
        $connection = $this->getPropelConnection();

        AdminCommentModule::addElementIndex($connection);

        $columns = $connection
            ->query("SHOW INDEX FROM `admin_comment` WHERE Key_name = '".AdminCommentModule::ELEMENT_INDEX."'")
            ->fetchAll(\PDO::FETCH_ASSOC);
        self::assertNotEmpty($columns);
        self::assertSame(['element_key', 'element_id'], array_column($columns, 'Column_name'));
    }

    private function hook(): BackHook
    {
        return new BackHook($this->getService(TheliaFormFactory::class));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function row(array $arguments): string
    {
        $event = new HookRenderEvent('orders.table-row', $arguments);

        $this->hook()->onListRow($event);

        return $event->dump();
    }

    private function comment(Order $order, ?Admin $author, string $text, string $createdAt): void
    {
        (new AdminComment())
            ->setElementKey('order')
            ->setElementId($order->getId())
            ->setAdminId($author?->getId())
            ->setComment($text)
            ->setCreatedAt($createdAt)
            ->save($this->getPropelConnection());
    }

    private function badgeText(string $cell): string
    {
        self::assertSame(1, preg_match('#<span class="badge[^"]*"[^>]*>([^<]*)</span>#', $cell, $match), $cell);

        return $match[1];
    }

    /**
     * The blocks of the HTML tooltip, each as [class, author, text], after checking it holds no element but its own.
     *
     * @return list<array{0: ?string, 1: ?string, 2: string}>
     */
    private function blocks(string $cell): array
    {
        self::assertSame(1, preg_match('# data-bs-html="true"[^>]* data-bs-title="([^"]*)"#', $cell, $match), $cell);
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8"><body>'.html_entity_decode($match[1], \ENT_QUOTES | \ENT_HTML5, 'UTF-8').'</body>', \LIBXML_NOERROR | \LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        self::assertSame(0, $xpath->query('//body//*[not(self::div or self::strong or self::small or self::br)]')->length, 'Only the blocks, the author, the date and the line break are markup.');

        $blocks = [];
        foreach ($xpath->query('//body/div') as $block) {
            $author = $xpath->query('strong', $block)->item(0);
            // The text of the comment follows the line break of the heading (author, date); a block without heading is text only.
            $text = '';
            $afterHeading = 0 === $xpath->query('br', $block)->length;
            foreach ($block->childNodes as $node) {
                if ($node instanceof \DOMElement && 'br' === $node->nodeName) {
                    $afterHeading = true;
                } elseif ($afterHeading && $node instanceof \DOMText) {
                    $text .= $node->textContent;
                }
            }
            $blocks[] = [$block->hasAttribute('class') ? $block->getAttribute('class') : null, $author?->textContent, $text];
        }

        return $blocks;
    }

    /**
     * The date and time of each block of the HTML tooltip.
     *
     * @return list<string>
     */
    private function dates(string $cell): array
    {
        self::assertSame(1, preg_match('# data-bs-title="([^"]*)"#', $cell, $match), $cell);
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8"><body>'.html_entity_decode($match[1], \ENT_QUOTES | \ENT_HTML5, 'UTF-8').'</body>', \LIBXML_NOERROR | \LIBXML_NOWARNING);

        return array_map(static fn (\DOMNode $node): string => $node->textContent, iterator_to_array((new \DOMXPath($document))->query('//body/div/small')));
    }

    private function date(string $createdAt): string
    {
        return BackHook::tooltipDate(new \DateTime($createdAt), Translator::getInstance()->getLocale());
    }

    private function tooltip(string $cell): string
    {
        self::assertSame(1, preg_match('# data-bs-toggle="tooltip"[^>]* title="([^"]*)"#', $cell, $match), $cell);

        return html_entity_decode($match[1], \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }
}
