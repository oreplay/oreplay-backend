<?php

declare(strict_types = 1);

namespace Results\Model\Entity;

use Cake\Database\Schema\TableSchema;
use Cake\Database\Schema\TableSchemaInterface;
use Cake\I18n\FrozenTime;
use RestApi\Model\Entity\RestApiEntity;

class AppEntity extends RestApiEntity
{
    public function fastPatch(array $data, TableSchema $schema, string $timezone)
    {
        foreach ($this->_storableFieldsSentIn($data, $schema, $timezone) as $field => $newFieldValue) {
            $this->_fields[$field] = $newFieldValue;
            $this->setDirty($field);
        }
        return $this;
    }

    public function patchChangedFields(array $data, TableSchema $schema, string $timezone): static
    {
        foreach ($this->_storableFieldsSentIn($data, $schema, $timezone) as $field => $newFieldValue) {
            $this->set($field, $newFieldValue);
        }
        return $this;
    }

    private function _storableFieldsSentIn(array $data, TableSchema $schema, string $timezone): array
    {
        $storableFields = [];
        foreach ($this->_accessible as $field => $isAccessible) {
            $newFieldValue = $data[$field] ?? null;
            if ($isAccessible === true && $newFieldValue !== null) {
                $colType = $schema->getColumn($field)['type'] ?? '';
                if ($colType === TableSchemaInterface::TYPE_TIMESTAMP_FRACTIONAL) {
                    $newFieldValue = new FrozenTime($newFieldValue);// convert frozen time
                    $newFieldValue = $newFieldValue->setTimezone($timezone);
                }
                $storableFields[$field] = $newFieldValue;
            }
        }
        return $storableFields;
    }
}
