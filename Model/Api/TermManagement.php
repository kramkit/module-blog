<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Api;

use KramKit\Blog\Api\Data\{Term, TermPage};
use KramKit\Blog\Api\TermManagementInterface;
use KramKit\Blog\Model\{Database, Library, Studio};
use Magento\Framework\Api\DataObjectHelper;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\{InputException, NoSuchEntityException};

class TermManagement implements TermManagementInterface
{
    public function __construct(
        private readonly Access $access,
        private readonly Validation $validation,
        private readonly Studio $studio,
        private readonly Database $sql,
        private readonly DataObjectHelper $objects
    ) {
    }

    public function listTerms(int $page = 1, int $pageSize = 25, string $kind = ''): TermPage
    {
        $this->access->requireResource('terms');
        $this->validation->page($page, $pageSize);
        $query = $this->sql->select('term');
        if ($kind !== '') {
            $this->validation->option($kind, array_keys(Library::TERMS));
            $query->where('kind = ?', $kind);
        }
        $count = (clone $query)->reset(Select::COLUMNS)->columns(new \Zend_Db_Expr('COUNT(*)'));
        $total = (int)$this->sql->db()->fetchOne($count);
        $rows = $this->sql->db()->fetchAll($query->order(['position ASC','name ASC','id ASC'])->limitPage($page, $pageSize));
        return new TermPage(array_map($this->record(...), $rows), $total);
    }

    public function getTerm(int $id): Term
    {
        $this->access->requireResource('terms');
        return $this->record($this->requireTerm($id));
    }

    public function createTerm(Term $term): Term
    {
        $this->access->requireResource('terms');
        if ($term->getId()) {
            throw new InputException(__('Omit the term ID when creating a term.'));
        }
        return $this->studio->transaction(function () use ($term): Term {
            $id = $this->studio->saveTerm($this->changes($term));
            return $this->record($this->requireTerm($id));
        });
    }

    public function updateTerm(int $id, Term $term): Term
    {
        $this->access->requireResource('terms');
        if ($term->getId() !== null && $term->getId() !== $id) {
            throw new InputException(__('Use the same term ID as the URL.'));
        }
        return $this->studio->transaction(function () use ($id, $term): Term {
            $current = $this->requireTerm($id);
            $locked = $this->sql->select('term')->where('kind = ?', $current['kind'])->forUpdate();
            $current = array_column($this->sql->db()->fetchAll($locked), null, 'id')[$id] ?? null;
            if (!$current) {
                throw new NoSuchEntityException(__('The term was not found.'));
            }
            if ($term->getKind() !== null && $term->getKind() !== $current['kind']) {
                throw new InputException(__('The type of an existing term cannot be changed.'));
            }
            $this->studio->saveTerm(array_replace($current, $this->changes($term)));
            return $this->record($this->requireTerm($id));
        });
    }

    public function deleteTerm(int $id): bool
    {
        $this->access->requireResource('terms');
        $this->access->requireResource('delete');
        $this->validation->id($id);
        $this->studio->deleteTerm($id);
        return true;
    }

    private function requireTerm(int $id): array
    {
        $this->validation->id($id);
        $row = $this->sql->db()->fetchRow($this->sql->select('term')->where('id = ?', $id));
        return $row ?: throw new NoSuchEntityException(__('The term was not found.'));
    }

    private function changes(Term $term): array
    {
        $data = $term->__toArray();
        unset($data['id']);
        return array_filter($data, static fn(mixed $value): bool => $value !== null);
    }

    private function record(array $row): Term
    {
        $record = new Term();
        $row['store_ids'] = array_map('intval', explode(',', $row['store_ids']));
        $this->objects->populateWithArray($record, $row, Term::class);
        return $record;
    }
}
