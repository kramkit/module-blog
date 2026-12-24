<?php
declare(strict_types=1);

namespace KramKit\Blog\Api;

use KramKit\Blog\Api\Data\Term;
use KramKit\Blog\Api\Data\TermPage;

/** @api */
interface TermManagementInterface
{
    /**
     * @param int $page
     * @param int $pageSize
     * @param string $kind
     * @return \KramKit\Blog\Api\Data\TermPage
     */
    public function listTerms(int $page = 1, int $pageSize = 25, string $kind = ''): TermPage;

    /**
     * @param int $id
     * @return \KramKit\Blog\Api\Data\Term
     */
    public function getTerm(int $id): Term;

    /**
     * @param \KramKit\Blog\Api\Data\Term $term
     * @return \KramKit\Blog\Api\Data\Term
     */
    public function createTerm(Term $term): Term;

    /**
     * @param int $id
     * @param \KramKit\Blog\Api\Data\Term $term
     * @return \KramKit\Blog\Api\Data\Term
     */
    public function updateTerm(int $id, Term $term): Term;

    /**
     * @param int $id
     * @return bool
     */
    public function deleteTerm(int $id): bool;
}
