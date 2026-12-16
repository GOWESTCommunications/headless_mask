<?php

namespace Friendsoftypo3\HeadlessMask\Utility;

class MaskElementsUtility
{
    public function setupComponentWiseTypoScript(): string {
        $tsStringComponent = '';
        $elements = $this->getElements();
        foreach ($elements as $theComponent => $elems) {
    
            $tsStringForFields = '';
            $fieldTsConfig = '';
            if ($fields = $elems['columnsOverrides']){
                foreach ($fields as $fieldKey => $field) {
                    // $fieldName = $field['label'] ? $this->dashesToCamelCase($field['label']) : $fieldKey;
                    $fieldName = $this->getTyposcriptFieldKey($fieldKey);
                    $fieldType = $this->getFieldType($fieldKey);
                    if (!key_exists($fieldKey, $GLOBALS['TCA'])) {
                        $fieldTsConfig .= $this->getFieldTypoScript($fieldType, $fieldKey, $fieldName, $field['config'] ?? []);
                    }
                    
                    if (key_exists($fieldKey, $GLOBALS['TCA'])) {
                        $nestedFieldTsConfig = '';
                        $nestedFields = $this->getNestedFields($GLOBALS['TCA'][$fieldKey]);
                        foreach($nestedFields as $nestedFieldKey => $nestedField) {
                            // $nestedFieldName = $nestedField['label'] ? $this->dashesToCamelCase($nestedField['label']) : $nestedFieldKey;
                            $nestedFieldName = $this->getTyposcriptFieldKey($nestedFieldKey);
                            $nestedFieldTsConfig .= $this->getFieldTypoScript($nestedField['type'], $nestedFieldKey, $nestedFieldName);
                        }

                        $tsStringForFields .="
                            $fieldName = TEXT
                            $fieldName {
                                dataProcessing {
                                    10 = FriendsOfTYPO3\Headless\DataProcessing\DatabaseQueryProcessor
                                    10 {
                                        table = $fieldKey
                                        where.field = uid
                                        pidInList.field = pid
                                        where.intval = 1
                                        where.dataWrap = parentid = |
                                        orderBy = sorting
                                        as = content
                                        fields {
                                           $nestedFieldTsConfig
                                        }
                                    }
                                }
                            }
                        ";
                    }
                }
                $tsStringComponent .=
                      $theComponent." =< lib.contentElementWithHeader
                    ".$theComponent." {
                        fields {
                            content {
                                fields {"
                                    .$fieldTsConfig.
                                    $tsStringForFields."
                                }
                            }
                        }
                    }
                ";
            }
        }
        return 'tt_content {'."\n"
            .$tsStringComponent.
        "\n".'}';
    }

    private function getElements(): array
    {
        $elements = [];
        if ($contents = $GLOBALS['TCA']['tt_content']['types']) {
            foreach ($contents as $cType => $content) {
                if (str_contains($cType, 'mask_')) {
                    $elements[$cType] = $content;
                }
            }
        }
        return $elements;
    }

    private function getTyposcriptFieldKey($key)
    {
        $key = str_replace("tx_mask_", "", $key);
        return $key;
    }

    private function dashesToCamelCase($string, $capitalizeFirstCharacter = false)
    {
        $str = str_replace([' ', '-'], '', ucwords(str_replace(' ', ' ', $string)));
        if (!$capitalizeFirstCharacter) {
            $str[0] = strtolower($str[0]);
        }
        return $str;
    }

    private function getNestedFields(mixed $nestedTCA)
    {
        $fields = [];
        foreach ($nestedTCA['columns'] as $fieldKey => $field) {
            if (str_contains($fieldKey, 'tx_mask_')) {
                $fields[$fieldKey]['type'] = $field['config']['type'];
                $fields[$fieldKey]['label'] = $field['label'];
            }
        }
        return $fields;

    }

    private function getFieldType(string $fieldKey)
    {
        return $GLOBALS['TCA']['tt_content']['columns'][$fieldKey]['config']['type'];
    }

    private function getFieldTypoScript(string $fieldType, string $fieldKey, string $fieldName, array $overrideConfig = [])
    {
        $fieldName = preg_replace('/[^a-zA-Z0-9_ -]/s','',$fieldName);
        return match ($fieldType) {
            'file', 'media', 'image' => "
                $fieldName = TEXT
                $fieldName {
                    dataProcessing {
                        10 = FriendsOfTYPO3\Headless\DataProcessing\FilesProcessor
                        10 {
                            references.fieldName = $fieldKey
                            as = image
                            processingConfiguration {
                                delayProcessing = 1
                            }
                        }
                    }
                }
            ",
            'link' => "
                $fieldName = TEXT
                $fieldName {
                    field = $fieldKey
                    as = link
                    typolink {
                        parameter {
                            field = $fieldKey
                        }
                        returnLast = url
                    }
                }
            ",
            default => $this->getNestedFieldTyposcript($fieldKey, $fieldName, $overrideConfig),
        };
    }

    private function getNestedFieldTyposcript(string $fieldKey, string $fieldName, array $overrideConfig = []) {
        if(key_exists($fieldKey, $GLOBALS['TCA'])) {
            $childFieldsTsConfig = '';
            $tsStringForFields = '';
            $nestedChildFields = $this->getNestedFields($GLOBALS['TCA'][$fieldKey]);

                foreach($nestedChildFields as $childKey => $childFieldsValue) {
                    // $childNestedFieldName = $childFieldsValue['label'] ? $this->dashesToCamelCase($childFieldsValue['label']) : $childKey;
                    $childNestedFieldName = $this->getTyposcriptFieldKey($childKey);
                    $childFieldsTsConfig .= $this->getFieldTypoScript($childFieldsValue['type'], $childKey, $childNestedFieldName);
                    $childFieldsTsConfig .= $this->getChildFieldTyposcript($childFieldsValue['type'], $childKey, $childNestedFieldName);
                }

                $tsStringForFields .="
                $fieldName = TEXT
                $fieldName {
                    dataProcessing {
                        10 = FriendsOfTYPO3\Headless\DataProcessing\DatabaseQueryProcessor
                        10 {
                            table = $fieldKey
                            where.field = uid
                            pidInList.field = pid
                            where.intval = 1
                            where.dataWrap = parentid = |
                            orderBy = sorting
                            as = content
                            fields {
                                $childFieldsTsConfig
                            }
                        }
                    }
                }
            ";
            return $tsStringForFields;
        } else {
            return "
                $fieldName = TEXT
                $fieldName {
                    field = $fieldKey
                    {$this->getParseFuncTypoScript($fieldKey, $overrideConfig)}
                }
            ";
        }
    }

    private function getChildFieldTyposcript(string $fieldType, string $fieldKey, string $fieldName) {
        $fieldName = preg_replace('/[^a-zA-Z0-9_ -]/s','',$fieldName);
        return match ($fieldType) {
            'file', 'media', 'image' => "
                $fieldName = TEXT
                $fieldName {
                    dataProcessing {
                        10 = FriendsOfTYPO3\Headless\DataProcessing\FilesProcessor
                        10 {
                            references.fieldName = $fieldKey
                            as = image
                            processingConfiguration {
                                delayProcessing = 1
                            }
                        }
                    }
                }
            ",
            'link' => "
                $fieldName = TEXT
                $fieldName {
                    field = $fieldKey
                    as = link
                    typolink {
                        parameter {
                            field = $fieldKey
                        }
                        returnLast = url
                    }
                }
            ",
            default => "
                $fieldName = TEXT
                $fieldName {
                    field = $fieldKey
                    {$this->getParseFuncTypoScript($fieldKey)}
                }
            ",
        };
    }

    /**
     * Plain input and text fields (no RTE) must not be parsed, so parseFunc is removed.
     * All other fields (e.g. RTE) keep the link parseFunc.
     */
    private function getParseFuncTypoScript(string $fieldKey, array $overrideConfig = []): string
    {
        $config = $GLOBALS['TCA']['tt_content']['columns'][$fieldKey]['config'] ?? null;
        if ($config === null) {
            foreach ($GLOBALS['TCA'] as $tableConfig) {
                if (isset($tableConfig['columns'][$fieldKey]['config'])) {
                    $config = $tableConfig['columns'][$fieldKey]['config'];
                    break;
                }
            }
        }
        $config = array_replace($config ?? [], $overrideConfig);
        $type = $config['type'] ?? '';
        $isRichtext = !empty($config['enableRichtext']);
        if (in_array($type, ['input', 'text'], true) && !$isRichtext) {
            return 'parseFunc >';
        }
        return 'parseFunc =< lib.parseFunc_links';
    }
}
