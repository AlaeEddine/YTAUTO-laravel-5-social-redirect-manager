<?php

namespace App\Services\Connectors;

/**
 * Resultat d'une tentative de publication.
 *  - ok=false + ambiguous=true  : reponse PERDUE : la publication a PU etre
 *    creee cote fournisseur sans que la reponse soit parvenue => statut
 *    "unconfirmed", verification obligatoire avant tout nouvel essai
 *    (master prompt §6.11 : jamais de renvoi aveugle).
 */
class PublishResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly ?string $externalId = null,
        public readonly ?string $permalinkUrl = null,
        public readonly ?int $httpStatus = null,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorMessage = null,
        public readonly bool $ambiguous = false,
        public readonly bool $needsReauth = false,
    ) {
    }

    public static function success(string $externalId, ?string $permalinkUrl, int $httpStatus): self
    {
        return new self(true, $externalId, $permalinkUrl, $httpStatus);
    }

    public static function failure(?int $httpStatus, string $errorCode, string $message, bool $needsReauth = false): self
    {
        return new self(false, null, null, $httpStatus, $errorCode, $message, false, $needsReauth);
    }

    public static function ambiguous(string $message): self
    {
        return new self(false, null, null, null, 'response_lost', $message, true);
    }
}
