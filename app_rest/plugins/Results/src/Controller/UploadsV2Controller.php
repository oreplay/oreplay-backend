<?php

declare(strict_types = 1);

namespace Results\Controller;

use App\Lib\Consts\CacheGrp;
use App\Lib\Exception\FinalResultsException;
use App\Lib\Exception\RankingStageException;
use App\Lib\FullBaseUrl;
use App\Lib\Rbac\Access\ChecksAccessItself;
use App\Lib\Rbac\Action;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Http\Exception\ConflictException;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\HttpException;
use Cake\Http\Exception\InternalErrorException;
use RestApi\Lib\Exception\DetailedException;
use RestApi\Lib\Exception\SilentException;
use Results\Lib\Import\Iof\IofUploadFactory;
use Results\Lib\Import\Iof\IofUploadOptions;
use Results\Lib\Import\StageUploadLock;
use Results\Lib\Import\UploadProcessor;
use Results\Lib\Publish\ClassResultsPublisher;
use Results\Lib\Publish\ControlChangedPublisher;
use Results\Lib\Publish\NchanChannel;
use Results\Lib\Publish\UploadProgressPublisher;
use Results\Lib\Publish\UploadPublisher;
use Results\Lib\Publish\UploadPublishers;
use Results\Lib\Publish\UploadedControlsPublisher;
use Results\Lib\Publish\WatchedControls;
use Results\Lib\UploadConfigChecker;
use Results\Lib\UploadHelper;
use Results\Lib\UploadMessage;
use Results\Lib\UploadMetrics;
use Results\Model\Table\ClassesTable;
use Results\Model\Table\EventsTable;
use Results\Model\Table\RawUploadsTable;
use Results\Model\Table\TokensTable;
use Results\Model\Entity\UploadLog;
use Results\Model\Table\UploadLogsTable;

class UploadsV2Controller extends ApiController
{
    private const int LOGGED_BODY_BYTES = 500;
    private const int MAX_LOGGED_IDENTIFIER_LENGTH = 36;

    private UploadMetrics $_metrics;
    private ClassesTable $Classes;
    // held for the lifetime of the request: the classes stream lazily from the buffered document
    private ?IofUploadFactory $_iofUploads = null;

    public function isPublicController(): bool
    {
        return true;
    }

    private function _clearUploadCache()
    {
        Cache::clearGroup(CacheGrp::UPLOAD_ENTITIES_GROUP, CacheGrp::UPLOAD);
    }

    private function _getHost()
    {
        $host = FullBaseUrl::host();
        if (str_contains($host, 'http://')) {
            return 'http://www.example.com';
        }
        if (str_contains($host, '127.0.0.1')) {
            return 'http://localhost';
        }
        return $host;
    }

    private function _addNew(UploadHelper $helper): array
    {
        $this->_clearUploadCache();
        if (Configure::read('debug')) {
            $this->_writeLastUploadJson($helper->getData(), TMP . 'lastUpload.json');
        }
        //$this->log('Uploading: ' . " \n\n" . json_encode($helper->getData()), \Psr\Log\LogLevel::DEBUG); // NOSONAR

        // the log row describes the upload, so the payload has to be understood before it can be written
        $type = $helper->validateConfigChecker()->preCheckType();
        $helper->assertTheStageTakesUploads();
        $lock = new StageUploadLock();
        if (!$lock->acquire($helper->getEventId(), $helper->getStageId())) {
            throw new ConflictException('An upload for this stage is still being processed');
        }
        try {
            $log = UploadLogsTable::load()->saveUploadLog($helper);

            $processor = new UploadProcessor($this->Classes, $this->_publishers($log));
            $processor->process($helper);
            RawUploadsTable::load()->saveFile($log, $helper);
        } finally {
            $lock->release();
        }

        $metrics = $helper->getMetrics();
        $metrics->endTotalTimer();
        return $metrics->toRestArray($type, $log->id);
    }

    private function _publishers(UploadLog $log): UploadPublisher
    {
        $publishers = [new UploadProgressPublisher($log)];
        if (NchanChannel::isConfigured()) {
            $channel = new NchanChannel();
            $publishers[] = new ClassResultsPublisher($channel, $log->id);
            $publishers[] = new UploadedControlsPublisher(
                new ControlChangedPublisher($channel, new WatchedControls()),
                $log->id
            );
        }
        return new UploadPublishers($publishers);
    }

    private function _assertUploaderAuthenticated(string $eventId): void
    {
        if (TokensTable::load()->isValidEventToken($eventId, $this->_getBearer())) {
            return;
        }
        EventsTable::load()->getAuthorizedEvent(
            $eventId,
            $this->_userIdFromAccessToken(),
            Action::FULL,
            $this->authorizer()
        );
    }

    private function _withReplayedUpload(array $data, string $eventId): array
    {
        $rawUploads = RawUploadsTable::load();
        $source = $rawUploads->findReUploadSource($data);
        if (!$source) {
            return $data;
        }
        $this->_assertUploaderAuthenticated($source->event_id);
        return $rawUploads->reUploadedDataOf($source, $eventId, $data['stage_id']);
    }

    private function _userIdFromAccessToken(): string
    {
        try {
            return (string)$this->getManualOauth()->verifyAuthorizationAndGetToken()->getUserId();
        } catch (InternalErrorException | SilentException $e) {
            // neither kind of token: keep the one answer clients already handle for a bad bearer
            throw new ForbiddenException('Invalid Bearer token', null, $e);
        }
    }

    /**
     * IOF XML reaches us as a raw string: no body parser is registered for it, which is the branch that
     * was always missing rather than plumbing. See docs/upload-xml-input.md 1.1.
     *
     * v2 only. v1 keeps its contract, see docs/uploads-v1-vs-v2.md.
     */
    private function _iofXmlHelper(string $body): UploadHelper
    {
        $this->_iofUploads = new IofUploadFactory($this->_metrics);
        return $this->_iofUploads->helperFor($body, $this->_iofUploadOptions());
    }

    private function _iofUploadOptions(): IofUploadOptions
    {
        return new IofUploadOptions(
            $this->request->getParam('eventID'),
            (string)$this->request->getQuery('stage_id'),
            (string)$this->request->getQuery('tz') ?: null,
            (string)$this->request->getQuery('upload_type') ?: null,
            $this->_isSchemaValidationRequested()
        );
    }

    private function _isSchemaValidationRequested(): bool
    {
        $requested = $this->request->getQuery('validate');
        if ($requested === null || $requested === '') {
            return true;
        }
        return filter_var($requested, FILTER_VALIDATE_BOOLEAN);
    }

    #[ChecksAccessItself('the event token, or events:f on the event')]
    protected function addNew($data)
    {
        $this->Classes = ClassesTable::load();
        $this->flatResponse = true;
        $this->_metrics = UploadMetrics::withoutSavedClasses();
        try {
            $eventId = $this->request->getParam('eventID');
            $this->_assertUploaderAuthenticated($eventId);
            // an XML body arrives as a raw string, so this branch has to come before anything that
            // expects an array: _withReplayedUpload() is typed array and would raise a TypeError
            if (is_string($data)) {
                $helper = $this->_iofXmlHelper($data);
            } else {
                $data = $this->_withReplayedUpload($data, $eventId);
                $helper = new UploadHelper($data, $eventId, $this->_metrics);
            }
            if ($this->_isReprocessAllRequested()) {
                $helper->reprocessAll();
            }
            $this->return = $this->_addNew($helper);
        } catch (\PDOException $e) {
            $this->log('Uploads PDOException: ' . self::_withCauses($e)
                . " \n\n" . $this->_loggablePayload($data, $e)
                . " \n\n" . json_encode($this->return)
            );
            $this->return = $this->respondError(self::_clientSafeMessage($e), $e);
        } catch (DetailedException $e) {
            $this->log('Uploads DetailedException: ' . self::_withCauses($e)
                . " \n" . $this->_loggablePayload($data, $e)
                . " \n" . $e->getTraceAsString());
            $this->return = $this->respondError($e->getMessage(), $e);
        } catch (\Throwable $e) {
            $this->log('Uploads GeneralException: ' . self::_withCauses($e)
                . " \n" . $this->_loggablePayload($data, $e)
                . " \n" . $e->getTraceAsString());
            $this->return = $this->respondError(self::_clientSafeMessage($e), $e);
        } finally {
            $this->_clearUploadCache();
        }
    }

    private function _loggablePayload(mixed $data, \Throwable $e): string
    {
        if ($e instanceof ForbiddenException) {
            return self::_whatARefusedRequestAskedFor($data);
        }
        if ($e instanceof ConflictException) {
            return 'payload not logged: stage ' . $this->_stageIdOfTheRequest($data) . ' was still importing';
        }
        if ($e instanceof FinalResultsException) {
            return 'payload not logged: stage ' . $this->_stageIdOfTheRequest($data) . ' has final results';
        }
        if ($e instanceof RankingStageException) {
            return 'payload not logged: stage ' . $this->_stageIdOfTheRequest($data) . ' holds a ranking';
        }
        if (is_string($data)) {
            return 'XML body of ' . strlen($data) . ' bytes, starting: '
                . mb_scrub(substr($data, 0, self::LOGGED_BODY_BYTES), 'UTF-8');
        }
        return self::_boundedJson(is_array($data) ? $data : []);
    }

    private function _stageIdOfTheRequest(mixed $data): string
    {
        $stageId = $this->request->getQuery('stage_id');
        if (!$stageId && is_array($data)) {
            $stageId = $data[UploadConfigChecker::ENVELOPE_KEY]['event']['stages'][0]['id'] ?? null;
        }
        return self::_identifierOf($stageId);
    }

    private static function _boundedJson(array $data): string
    {
        $json = (string)json_encode($data);
        if (strlen($json) <= self::LOGGED_BODY_BYTES) {
            return $json;
        }
        $transfer = $data[UploadConfigChecker::ENVELOPE_KEY] ?? [];
        return 'JSON body of ' . strlen($json) . ' bytes, configuration '
            . substr((string)json_encode($transfer['configuration'] ?? null), 0, self::LOGGED_BODY_BYTES)
            . ', event ' . self::_identifierOf($transfer['event']['id'] ?? null)
            . ', stages ' . implode(' ', self::_stageIdsOf($transfer['event']['stages'] ?? []));
    }

    private static function _stageIdsOf(mixed $stages): array
    {
        if (!is_array($stages)) {
            return [];
        }
        return array_map(fn($stage) => self::_identifierOf(is_array($stage) ? ($stage['id'] ?? null) : null), $stages);
    }

    private static function _whatARefusedRequestAskedFor(mixed $data): string
    {
        if (is_array($data) && RawUploadsTable::isReUploadRequest($data)) {
            return 'replay of raw upload ' . self::_identifierOf($data['raw_upload_id'])
                . ' into stage ' . self::_identifierOf($data['stage_id']);
        }
        return '(payload of a refused request not logged)';
    }

    private static function _identifierOf(mixed $value): string
    {
        $text = is_scalar($value) ? (string)$value : '';
        return substr((string)preg_replace('/[^A-Za-z0-9-]/', '', $text), 0, self::MAX_LOGGED_IDENTIFIER_LENGTH);
    }

    private static function _withCauses(\Throwable $e): string
    {
        $message = $e->getMessage();
        for ($cause = $e->getPrevious(); $cause; $cause = $cause->getPrevious()) {
            $message .= ' (caused by ' . $cause::class . ': ' . $cause->getMessage() . ')';
        }
        return $message;
    }

    // an HttpException carries a message meant for the client, such as the reason a token was
    // refused; anything else is unexpected, and only its type is safe to report
    private static function _clientSafeMessage(\Throwable $e): string
    {
        $message = $e instanceof HttpException ? $e->getMessage() : '';
        if ($message) {
            return $message;
        }
        $exploded = explode('\\', get_class($e));
        return (string)array_pop($exploded);
    }

    // v1 answers 202 for every failure because its contract with the desktop client says so. v2 is
    // free of that promise and answers a real status, so a client can tell a rejected upload from an
    // accepted one without parsing meta.human. See docs/uploads-v1-vs-v2.md
    private function respondError(string $message, \Throwable $e): array
    {
        $this->response = $this->response->withStatus($this->_errorStatus($e));
        return $this->_metrics->toRestArrayError(UploadMessage::error($this->_errorCode($e), $message));
    }

    private function _errorCode(\Throwable $e): string
    {
        $exploded = explode('\\', get_class($e));
        $name = (string)array_pop($exploded);
        $name = (string)preg_replace('/Exception$/', '', $name) ?: $name;
        if (strtoupper($name) === $name) {
            return strtolower($name);
        }
        return strtolower((string)preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }

    // the range is the filter, not the class: RecordNotFoundException is not an HttpException but
    // carries a real 404, while a PDOException carries a SQLSTATE such as 23000 that must not escape
    private function _errorStatus(\Throwable $e): int
    {
        $code = $e->getCode();
        if (is_int($code) && $code >= 400 && $code <= 599) {
            return $code;
        }
        return 500;
    }

    private function _getBearer(): ?string
    {
        $auth = $this->getRequest()->getHeader('Authorization')[0] ?? null;
        if (!$auth) {
            return null;
        }
        return substr($auth, strlen('Bearer '));
    }

    private function _isReprocessAllRequested(): bool
    {
        return filter_var($this->getRequest()->getQuery('reprocess_all'), FILTER_VALIDATE_BOOLEAN);
    }

    private function _writeLastUploadJson(array $content, string $path)
    {
        $file = new \SplFileObject($path, 'w+');
        $file->fwrite(json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}
