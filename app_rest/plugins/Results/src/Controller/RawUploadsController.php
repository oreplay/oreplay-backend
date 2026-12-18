<?php

declare(strict_types = 1);

namespace Results\Controller;

use App\Lib\FullBaseUrl;
use App\Lib\Rbac\Access\PublicAccess;
use Cake\Http\Exception\BadRequestException;
use Cake\I18n\FrozenTime;
use Results\Lib\Rbac\Access\EventSecret;
use Results\Lib\Rbac\Access\EventToken;
use Results\Lib\UploadHelper;
use Results\Lib\UploadMetrics;
use Results\Model\Entity\UploadLog;
use Results\Model\Table\RawUploadsTable;
use Results\Model\Table\UploadLogsTable;

class RawUploadsController extends ApiController
{
    public function isPublicController(): bool
    {
        return true;
    }

    #[EventSecret]
    protected function getList()
    {
        $secret = $this->request->getParam('eventID');
        $stageId = $this->request->getQuery('stage_id');
        $res = UploadLogsTable::load()->getByEventId(EventSecret::eventIdIn($secret), $stageId);
        $toRet = [];
        /** @var UploadLog $record */
        foreach ($res as $record) {
            $url = FullBaseUrl::host().'/api/v1/events/'.$secret.'/rawUploads/';
            $elem = $record->toSimpleArray($url);
            if (!$stageId) {
                $elem['link_stage'] = $url . '?stage_id='.$record->stage_id;
            }
            $toRet[] = $elem;
        }
        $this->return = $toRet;
    }

    #[EventSecret]
    protected function getData($id)
    {
        $eventId = EventSecret::eventIdIn($this->request->getParam('eventID'));

        $created = new FrozenTime($id);
        if (!$created) {
            throw new BadRequestException('Invalid cretaed time');
        }
        $raw = RawUploadsTable::load()->getFirstCreated($created, $eventId);
        $content = json_decode($raw->file_data, true);
        $this->_writeLastUploadJson($content, TMP . 'rawFileData.json');
        $raw->file_data = $content;
        $this->return = $raw;
    }

    private function _writeLastUploadJson(array $content, string $path)
    {
        $file = new \SplFileObject($path, 'w+');
        $file->fwrite(json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    #[EventToken]
    protected function addNew($data)
    {
        $helper = new UploadHelper($data, $this->request->getParam('eventID'), new UploadMetrics());
        $helper->validateConfigChecker();

        $log = UploadLogsTable::load()->saveUploadLog($helper);
        RawUploadsTable::load()->saveFile($log, $helper);
        $this->return = $log;
    }

    #[PublicAccess]
    protected function delete($id)
    {
        if ($id !== 'old') {
            throw new BadRequestException('Only "old" deletion is allowed');
        }
        RawUploadsTable::load()->hardDeleteOld();
        $this->return = false;
    }
}
