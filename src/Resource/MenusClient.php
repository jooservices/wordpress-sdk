<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\MenuDeletion;
use JOOservices\WordPressSdk\Dto\MenuRecord;
use JOOservices\WordPressSdk\Dto\MenuWrite;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Dto\TermRecord;
use JOOservices\WordPressSdk\SiteClient;

/** Typed classic-menu CRUD using the shared term transport and pagination. */
final readonly class MenusClient
{
    private TaxonomyTermsClient $terms;

    public function __construct(SiteClient $site)
    {
        $this->terms = new TaxonomyTermsClient($site, 'wp/v2/menus', 'nav_menu', false);
    }

    public function create(MenuWrite $write): MenuRecord
    {
        return MenuRecord::fromTerm($this->terms->create($write->toTermWrite()));
    }

    /** @param array<string, mixed> $filters
     *  @return Page<MenuRecord>
     */
    public function list(array $filters = []): Page
    {
        return self::typedPage($this->terms->list($filters));
    }

    /** @param array<string, mixed> $filters
     *  @return Page<MenuRecord>
     */
    public function page(array $filters = [], int $number = 1): Page
    {
        return self::typedPage($this->terms->page($filters, $number));
    }

    /** @param string|list<string>|null $fields */
    public function get(int $id, string $context = 'view', string | array | null $fields = null): MenuRecord
    {
        return MenuRecord::fromTerm($this->terms->get($id, $context, $fields));
    }

    public function update(int $id, MenuWrite $write): MenuRecord
    {
        return MenuRecord::fromTerm($this->terms->update($id, $write->toTermWrite()));
    }

    public function replace(int $id, MenuWrite $write): MenuRecord
    {
        return MenuRecord::fromTerm($this->terms->replace($id, $write->toTermWrite()));
    }

    public function patch(int $id, MenuWrite $write): MenuRecord
    {
        return MenuRecord::fromTerm($this->terms->patch($id, $write->toTermWrite()));
    }

    public function delete(int $id): MenuDeletion
    {
        return new MenuDeletion(MenuRecord::fromTerm($this->terms->delete($id)->record));
    }

    /** @param Page<TermRecord> $page
     *  @return Page<MenuRecord>
     */
    private static function typedPage(Page $page): Page
    {
        return new Page(
            array_map(static fn(TermRecord $term): MenuRecord => MenuRecord::fromTerm($term), $page->items),
            $page->number,
            $page->total,
            $page->totalPages,
            $page->nextPage,
            $page->previousPage,
            $page->filters,
        );
    }
}
