<?php

declare(strict_types = 1);

namespace App\Controller;

use App\Controller\Component\OAuthServerComponent;
use App\Lib\I18n\LegacyI18n;
use App\Lib\Oauth\OAuthServer;
use App\Lib\Rbac\Access\AccessGuard;
use App\Lib\Rbac\Access\AccessRequest;
use App\Lib\Rbac\Authorizer;
use RestApi\Controller\Component\ApiRestCorsComponent;
use RestApi\Controller\RestApiController;

/**
 * @property OAuthServerComponent $OAuthServer
 */
abstract class ApiController extends RestApiController
{
    const ROUTE_PREFIX = '/api/v1';

    private $_localOauth = null;
    private ?Authorizer $_authorizer = null;
    private ApiRestCorsComponent $ApiCors;
    public $OAuthServer;

    protected function authorizer(): Authorizer
    {
        $this->_authorizer ??= new Authorizer();
        return $this->_authorizer;
    }

    public function main($id = null, $secondParam = null)
    {
        $resourceId = $id === null ? null : (string)$id;
        $handler = AccessGuard::handlerFor($this->getRequest()->getMethod(), $resourceId);
        if ($handler !== null && $secondParam === null) {
            $request = new AccessRequest($this->getRequest(), $resourceId, fn () => $this->_authenticatedUserId());
            AccessGuard::enforce(static::class, $handler, $request, $this->authorizer());
        }
        return parent::main($id, $secondParam);
    }

    private function _authenticatedUserId(): string
    {
        if ($this->isPublicController()) {
            return (string)$this->getManualOauth()->verifyAuthorizationAndGetToken()->getUserId();
        }
        return (string)$this->OAuthServer->getUserID();
    }

    protected function _setUserLang(): void
    {
    }

    protected function _loadOAuthServerComponent(): OAuthServerComponent
    {
        /** @var OAuthServerComponent $oauthComponent */
        $oauthComponent = $this->loadComponentFromClass(OAuthServerComponent::class);
        $this->OAuthServer = $oauthComponent;
        return $this->OAuthServer;
    }

    protected function _loadCorsComponent(): ApiRestCorsComponent
    {
        $this->ApiCors = ApiRestCorsComponent::load($this);
        return $this->ApiCors;
    }

    protected function _setLanguage(): void
    {
        LegacyI18n::setDefaultLocale();
    }

    /**
     * @deprecated use getManualOauth() instead, only use getLocalOauth for overwriting
     */
    protected function getLocalOauth(): OAuthServer
    {
        if ($this->_localOauth) {
            return $this->_localOauth;
        }
        $this->_localOauth = new OAuthServer();
        $this->_localOauth->setupOauth($this);
        return $this->_localOauth;
    }
}
