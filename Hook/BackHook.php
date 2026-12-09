<?php
/*************************************************************************************/
/*      This file is part of the Thelia package.                                     */
/*                                                                                   */
/*      Copyright (c) OpenStudio                                                     */
/*      email : dev@thelia.net                                                       */
/*      web : http://www.thelia.net                                                  */
/*                                                                                   */
/*      For the full copyright and license information, please view the LICENSE.txt  */
/*      file that was distributed with this source code.                             */
/*************************************************************************************/


namespace AdminComment\Hook;

use AdminComment\AdminComment;
use AdminComment\Form\AdminCommentCreateForm;
use AdminComment\Form\AdminCommentUpdateForm;
use AdminComment\Model\AdminCommentQuery;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\AdminQuery;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Core\Event\Hook\HookRenderBlockEvent;
use Thelia\Core\Event\Hook\HookRenderEvent;
use Thelia\Core\Form\TheliaFormFactory;
use Thelia\Core\Hook\BaseHook;
use Thelia\Core\Template\Parser\ParserResolver;
use Thelia\Core\Translation\Translator;

class BackHook extends BaseHook
{
    /** Comments shown in the tooltip of the order list, the most recent first. */
    public const TOOLTIP_COMMENTS = 5;

    /** Characters of a comment shown in that tooltip; a longer one is cut and ends with an ellipsis. */
    public const TOOLTIP_COMMENT_LENGTH = 300;

    public function __construct(
        private readonly TheliaFormFactory $formFactory,
        ?EventDispatcherInterface $dispatcher = null,
        ?ParserResolver $parserResolver = null,
    ) {
        parent::__construct($dispatcher, $parserResolver);
    }

    public static function getSubscribedHooks(): array
    {
        return [
            'module.configuration' => [
                ['type' => 'back', 'method' => 'onModuleConfiguration'],
            ],
            'main.after-content' => [
                ['type' => 'back', 'method' => 'onMainAfterContent'],
            ],
            'main.footer-js' => [
                ['type' => 'back', 'method' => 'onMainFooterJs'],
            ],
            'category.edit-js' => [
                ['type' => 'back', 'method' => 'onEditJs'],
            ],
            'product.edit-js' => [
                ['type' => 'back', 'method' => 'onEditJs'],
            ],
            'folder.edit-js' => [
                ['type' => 'back', 'method' => 'onEditJs'],
            ],
            'content.edit-js' => [
                ['type' => 'back', 'method' => 'onEditJs'],
            ],
            'customer.edit-js' => [
                ['type' => 'back', 'method' => 'onEditJs'],
            ],
            'order.edit-js' => [
                ['type' => 'back', 'method' => 'onEditJs'],
            ],
            'coupon.update-js' => [
                ['type' => 'back', 'method' => 'onEditJs'],
            ],
            'category.tab' => [
                ['type' => 'back', 'method' => 'onEditTab'],
            ],
            'product.tab' => [
                ['type' => 'back', 'method' => 'onEditTab'],
            ],
            'folder.tab' => [
                ['type' => 'back', 'method' => 'onEditTab'],
            ],
            'content.tab' => [
                ['type' => 'back', 'method' => 'onEditTab'],
            ],
            'order.tab' => [
                ['type' => 'back', 'method' => 'onEditTab'],
            ],
            'orders.table-header' => [
                ['type' => 'back', 'method' => 'onListHeader'],
            ],
            'orders.table-row' => [
                ['type' => 'back', 'method' => 'onListRow'],
            ],
        ];
    }

    public function onModuleConfiguration(HookRenderEvent $event): void
    {
        $event->add(
            $this->render('AdminComment/module-configuration.html.twig')
        );
    }

    public function onMainAfterContent(HookRenderEvent $event): void
    {
        $createForm = $this->formFactory->createForm(AdminCommentCreateForm::getName());
        $updateForm = $this->formFactory->createForm(AdminCommentUpdateForm::getName());

        $event->add(
            $this->render('main-after-content.html.twig', [
                'form' => $createForm->createView()->getView(),
                'update_form' => $updateForm->createView()->getView(),
                'labels' => $this->boLabels(),
            ])
        );
    }

    // Translated server-side: the default-twig Twig |trans uses the Symfony translator, which
    // does not know the module domains, so rendering in the template falls back to English.
    private function boLabels(): array
    {
        $translator = Translator::getInstance();
        $domain = 'admincomment.bo.default';

        return [
            'admin_comments' => $translator->trans('Admin Comments', [], $domain),
            'save' => $translator->trans('Save', [], $domain),
            'edit' => $translator->trans('Edit this comment', [], $domain),
            'delete' => $translator->trans('Delete this comment', [], $domain),
            'message' => $translator->trans('Message', [], $domain),
        ];
    }

    public function onMainFooterJs(HookRenderEvent $event): void
    {
        $event->add(
            $this->render('main-footer-js.html.twig')
        );
    }

    public function onEditJs(HookRenderEvent $event): void
    {
        $params = $this->getParameters($event);

        if (!empty($params)) {
            $event->add(
                $this->render('edit-js.html.twig', $params)
            );
        }
    }

    public function onEditTab(HookRenderBlockEvent $event): void
    {
        $params = $this->getTabParameters($event);

        if (empty($params['key'])) {
            return;
        }

        $count = AdminCommentQuery::create()
            ->filterByElementKey($params['key'])
            ->filterByElementId((int) $event->getArgument('id'))
            ->count();

        $event->add([
            'id'      => 'admin-comment',
            'title'   => Translator::getInstance()->trans(
                'Comment (%count)',
                ['%count' => $count],
                AdminComment::MESSAGE_DOMAIN
            ),
            'content' => '',
        ]);
    }

    public function onListHeader(HookRenderEvent $event): void
    {
        $event->add(
            '<th scope="col" class="text-center">'
            . self::escape(Translator::getInstance()->trans('Comment', [], AdminComment::MESSAGE_DOMAIN))
            . '</th>'
        );
    }

    /**
     * Number of comments of the order, and the comments themselves on hover, the most recent first.
     * The Twig order list passes the order as row_id, the Smarty one as order_id.
     */
    public function onListRow(HookRenderEvent $event): void
    {
        $orderId = $event->getArgument('order_id') ?? $event->getArgument('row_id');
        if (!is_numeric($orderId)) {
            $event->add('<td class="text-center"></td>');

            return;
        }

        $comments = AdminCommentQuery::create()
            ->filterByElementKey('order')
            ->filterByElementId((int) $orderId)
            ->orderByCreatedAt(Criteria::DESC)
            ->orderById(Criteria::DESC)
            ->find();

        $count = \count($comments);
        if ($count === 0) {
            $event->add('<td class="text-center"></td>');

            return;
        }

        // Authors read apart, in one query: a join would hydrate an empty Admin for a comment whose author was deleted.
        $authorIds = array_values(array_unique(array_filter(array_map(
            static fn ($comment): ?int => $comment->getAdminId(),
            iterator_to_array($comments)
        ))));
        $authors = [];
        if ($authorIds !== []) {
            foreach (AdminQuery::create()->filterById($authorIds, Criteria::IN)->find() as $author) {
                $authors[$author->getId()] = $author;
            }
        }

        $lines = [];
        $blocks = [];
        $older = 0;
        $locale = Translator::getInstance()->getLocale();
        foreach ($comments as $comment) {
            $text = trim((string) $comment->getComment());
            if ($text === '') {
                continue;
            }
            // The most recent comments only, each cut to a few lines: the tooltip stays within the screen, and a
            // last line says how many older comments the order page holds.
            if (\count($blocks) === self::TOOLTIP_COMMENTS) {
                ++$older;

                continue;
            }
            if (mb_strlen($text) > self::TOOLTIP_COMMENT_LENGTH) {
                $text = rtrim(mb_substr($text, 0, self::TOOLTIP_COMMENT_LENGTH)) . '…';
            }
            $admin = $authors[$comment->getAdminId()] ?? null;
            $name = null === $admin
                ? null
                : mb_substr((string) $admin->getFirstname(), 0, 1) . '. ' . $admin->getLastname();
            $createdAt = $comment->getCreatedAt();
            $date = $createdAt instanceof \DateTimeInterface ? self::tooltipDate($createdAt, $locale) : null;
            $heading = implode(', ', array_filter([$name, $date], static fn (?string $part): bool => null !== $part));
            $lines[] = $heading === '' ? $text : '[' . $heading . '] ' . $text;
            // One block per comment, a rule above every block but the first: a comment of several paragraphs no
            // longer runs into the next one. A heading line with the author in bold and, on the right, the date and time.
            $blocks[] = '<div' . ($blocks === [] ? '' : ' class="border-top border-secondary mt-2 pt-2"') . '>'
                . ($heading === '' ? '' : '<div class="d-flex gap-3">'
                    . (null === $name ? '' : '<strong>' . self::escape($name) . '</strong>')
                    . (null === $date ? '' : '<small class="ms-auto text-nowrap opacity-75">' . self::escape($date) . '</small>')
                    . '</div>')
                . self::escape($text)
                . '</div>';
        }
        if ($older > 0) {
            $notice = Translator::getInstance()->trans(
                $older === 1 ? '+ 1 older comment on the order page' : '+ %count older comments on the order page',
                ['%count' => $older],
                AdminComment::MESSAGE_DOMAIN
            );
            $lines[] = $notice;
            $blocks[] = '<div class="border-top border-secondary mt-2 pt-2 fst-italic">' . self::escape($notice) . '</div>';
        }

        // The tooltip renders the blocks (data-bs-title, HTML whose texts are escaped, then sanitized by Bootstrap);
        // the title keeps the comments as plain text, one per line, for a browser or a screen reader without it.
        // Orange, as the counter of the Thelia 2 back office; a theme sets its own colours with the two custom properties.
        $badgeAttributes = 'class="badge admin-comment-count" style="background-color: var(--admin-comment-count-bg, var(--bs-orange)); color: var(--admin-comment-count-color, #000)"';
        $badge = $lines === []
            ? \sprintf('<span %s>%d</span>', $badgeAttributes, $count)
            : \sprintf(
                '<span %s tabindex="0" data-bs-toggle="tooltip" data-bs-html="true" data-bs-custom-class="bo-order-items-tooltip" data-bs-title="%s" title="%s">%d</span>',
                $badgeAttributes,
                self::escape(implode('', $blocks)),
                self::escape(implode("\n", $lines)),
                $count
            );

        $event->add('<td class="text-center">' . $badge . '</td>');
    }

    /**
     * Date and time of a comment in the tooltip, in the short format of the back office language
     * (27/08/2026 10:34 in French, 8/27/26, 10:34 AM in English).
     */
    public static function tooltipDate(\DateTimeInterface $date, string $locale): string
    {
        $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::SHORT, \IntlDateFormatter::SHORT, $date->getTimezone());
        $formatted = $formatter->format($date);

        return false === $formatted ? $date->format('Y-m-d H:i') : $formatted;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }

    protected function getParameters(HookRenderEvent $event): array
    {
        $out = [];

        $authorizedHook = [
            'category.edit-js',
            'product.edit-js',
            'folder.edit-js',
            'content.edit-js',
            'customer.edit-js',
            'order.edit-js',
            'coupon.update-js',
        ];

        foreach ($authorizedHook as $hookName) {
            if (false !== strpos($event->getCode(), $hookName)) {
                $key = explode('.', $hookName)[0];
                $id = (int) $event->getArgument($key . '_id');
                // try to get from url
                if (0 === $id) {
                    $id = (int) $this->getRequest()->query->get($key . '_id', 0);
                }
                if (0 !== $id) {
                    $out = [
                        'key' => $key,
                        'id'  => $id,
                    ];
                }
                break;
            }
        }

        return $out;
    }

    protected function getTabParameters(HookRenderBlockEvent $event): array
    {
        $out = [];

        $authorizedHook = [
            'category.tab',
            'product.tab',
            'folder.tab',
            'content.tab',
            'order.tab',
        ];

        foreach ($authorizedHook as $hookName) {
            if (false !== strpos($event->getCode(), $hookName)) {
                $key = explode('.', $hookName)[0];
                $out['key'] = $key;
            }
        }

        return $out;
    }
}
