<?php

namespace foundbrand\mcptools\models;

use craft\base\Model;

class Settings extends Model
{
    /** When false, none of this plugin's tools, prompts, or resources are offered on Craft's MCP server. */
    public bool $enabled = true;

    /** @var list<string> Tool names (without the found_ prefix) to hide. */
    public array $disabledTools = [];

    /** @var list<string> */
    public array $disabledPrompts = [];

    /** @var list<string> */
    public array $disabledResources = [];

    public bool $enableDangerousTools = false;

    public bool $enableTinker = false;

    public int $maxResponseBytes = 1048576;

    public string $entryWriteMode = 'draft';

    /** Largest file found_upload_asset accepts, from a URL or base64, in bytes. Default 20 MB. */
    public int $assetUploadMaxBytes = 20971520;

    /** Extra guidance appended to the instructions Craft's MCP server sends on connect. */
    public string $additionalInstructions = '';

    /** When true, entry write tools include a Craft preview-token URL when the section has a URL. */
    public bool $previewUrls = true;

    /**
     * Preview link lifetime in seconds. Null uses Craft’s `previewTokenDuration` / default.
     */
    public ?int $previewTokenDuration = null;

    public function __construct($config = [])
    {
        if (isset(\Craft::$app) && \Craft::$app->env === 'production') {
            $this->enableDangerousTools = false;
            $this->enableTinker = false;
        }

        parent::__construct($config);
    }

    public function defineRules(): array
    {
        return [
            [['enabled', 'enableDangerousTools', 'enableTinker', 'previewUrls'], 'boolean'],
            [['disabledTools', 'disabledPrompts', 'disabledResources'], 'each', 'rule' => ['string']],
            [['maxResponseBytes'], 'integer', 'min' => 0],
            [['assetUploadMaxBytes'], 'integer', 'min' => 1024],
            [['entryWriteMode'], 'in', 'range' => ['draft', 'live']],
            [['previewTokenDuration'], 'integer', 'min' => 60, 'skipOnEmpty' => true],
            [['additionalInstructions'], 'string'],
        ];
    }
}
