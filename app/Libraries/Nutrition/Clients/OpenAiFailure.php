<?php

namespace App\Libraries\Nutrition\Clients;

/** An OpenAI call that failed; `kind` says how (see OpenAiClient::json). */
class OpenAiFailure extends \RuntimeException
{
    /** @var string */
    public $kind;

    public function __construct(string $kind, string $detail)
    {
        parent::__construct($detail);
        $this->kind = $kind;
    }
}
