<?php

declare(strict_types=1);

namespace app\core\rest;

use app\core\exceptions\ValidationException;
use Override;
use yii\base\Model;
use yii\data\Pagination;
use yii\rest\Serializer as YiiSerializer;

use function array_key_exists;

/**
 * Lists as `{ items, total, _meta: { totalCount, pageCount, currentPage, perPage } }`, without
 * HATEOAS links, and a model's validation errors as `{ errors: { field: [messages] } }` (which
 * the ResponseHandler turns into a 422 problem).
 */
class Serializer extends YiiSerializer
{
    #[Override]
    public $collectionEnvelope = 'items';

    /**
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
     * @return array{errors: array<string, list<string>>}
     */
    protected function serializeModelErrors($model): array
    {
        $this->response?->setStatusCode(422, 'Data Validation Failed.');

        return ['errors' => ValidationException::errorsOf($model)];
    }
}
