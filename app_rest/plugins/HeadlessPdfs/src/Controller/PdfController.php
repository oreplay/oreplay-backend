<?php

declare(strict_types = 1);

namespace HeadlessPdfs\Controller;

use App\Controller\ApiController;
use App\Lib\Rbac\Access\SignedIn;
use HeadlessPdfs\Lib\Pdf\PdfBookRenderer;
use HeadlessPdfs\Lib\Pdf\PdfBookValidator;

class PdfController extends ApiController
{
    public function isPublicController(): bool
    {
        return false;
    }

    protected function getMandatoryParams(): array
    {
        return [];
    }

    #[SignedIn]
    protected function addNew($data)
    {
        $pdfBook = PdfBookValidator::validate($data['pdfBook'] ?? null);
        if ($this->isRunDryRequested($data)) {
            $this->return = $data['pdfBook'];
        } else {
            $this->return = new PdfBookRenderer($pdfBook);
        }
    }

    private function isRunDryRequested($data): bool
    {
        return ($data['runDry'] ?? false) === true;
    }
}
