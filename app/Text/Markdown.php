<?php

declare(strict_types=1);

namespace App\Text;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\TaskList\TaskListExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\Text;

/** The one renderer for long-text fields (ADR 0038). Stateless, so one instance serves every Octane request. */
final class Markdown
{
    private static ?MarkdownConverter $converter = null;

    public static function toHtml(string $markdown): string
    {
        if (trim($markdown) === '') {
            return '';
        }

        return rtrim(self::converter()->convert($markdown)->getContent());
    }

    private static function converter(): MarkdownConverter
    {
        if (self::$converter !== null) {
            return self::$converter;
        }
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new TableExtension);
        $environment->addExtension(new StrikethroughExtension);
        $environment->addExtension(new TaskListExtension);
        $environment->addExtension(new AutolinkExtension);
        // Every link is marked, and an image becomes a plain link so nothing loads (a security tool must not beacon).
        $environment->addEventListener(DocumentParsedEvent::class, static function (DocumentParsedEvent $event): void {
            foreach (iterator_to_array($event->getDocument()->iterator(), false) as $node) {
                if ($node instanceof Link) {
                    $node->data->set('attributes/rel', 'noopener noreferrer nofollow');
                }
                if (! $node instanceof Image) {
                    continue;
                }
                $alt = '';
                foreach ($node->children() as $child) {
                    $alt .= $child instanceof Text ? $child->getLiteral() : '';
                }
                $link = new Link($node->getUrl(), $alt === '' ? $node->getUrl() : $alt, $node->getTitle());
                $link->data->set('attributes/rel', 'noopener noreferrer nofollow');
                $node->replaceWith($link);
            }
        });

        return self::$converter = new MarkdownConverter($environment);
    }
}
