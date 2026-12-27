<?php

declare(strict_types=1);

namespace app\core\rest;

use app\core\exceptions\ValidationException;
use Override;
use yii\base\Model;
use yii\data\DataProviderInterface;
use yii\data\Pagination;
use yii\rest\Serializer as YiiSerializer;

/**
 * Lists as `{ items, total, _meta: { totalCount, pageCount, currentPage, perPage } }`, without
 * HATEOAS links. A model returned with validation errors (CreateAction, UpdateAction) throws a
 * ValidationException, so it answers the same 422 problem as any other invalid input.
 */
final class Serializer extends YiiSerializer
{
    /** @var string|null */
    #[Override]
    public $collectionEnvelope = 'items';

    /**
     * @param DataProviderInterface $dataProvider
     *
     * @return array<string, mixed>
     */
    protected function serializeDataProvider($dataProvider): array
    {
        /** @var array<string, mixed> $result */
        $result = parent::serializeDataProvider($dataProvider);
        if (!array_key_exists('total', $result)) {
            $result['total'] = $dataProvider->getTotalCount();
        }

        return $result;
    }

    /**
     * @param Pagination $pagination
     *
     * @return array<string, mixed>
     */
    protected function serializePagination($pagination): array
    {
        return [
            'total' => $pagination->totalCount,
            $this->metaEnvelope => [
                'totalCount' => $pagination->totalCount,
                'pageCount' => $pagination->getPageCount(),
                'currentPage' => $pagination->getPage() + 1,
                'perPage' => $pagination->getPageSize(),
            ],
        ];
    }

    /**
     * @param Model $model
     *
     * @throws ValidationException
     */
    protected function serializeModelErrors($model): never
    {
        throw new ValidationException($model->getErrors());
    }
}
