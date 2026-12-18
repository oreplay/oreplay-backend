<?php

declare(strict_types = 1);

namespace App\Controller;

use App\Lib\Emails\ResetPassword;
use App\Lib\Rbac\Access\PublicAccess;
use App\Lib\ResetPasswordCode;
use App\Model\Table\UsersTable;
use Cake\Http\Exception\BadRequestException;

class ResetPasswordController extends ApiController
{
    private UsersTable $Users;

    public function initialize(): void
    {
        parent::initialize();
        $this->Users = UsersTable::load();
    }

    public function isPublicController(): bool
    {
        return true;
    }

    #[PublicAccess]
    protected function addNew($data)
    {
        $emailAddress = $data['email'] ?? null;
        if (!$emailAddress) {
            throw new BadRequestException('Email is required');
        }
        $user = $this->Users->getUserByEmail($emailAddress);
        if ($user && ResetPasswordCode::canGenerateFor($user)) {
            $email = new ResetPassword($user);
            $email->sendOrFail();
        }
        $this->return = false;
    }

    #[PublicAccess]
    protected function edit($id, $data)
    {
        $code = $id;
        $emailAddress = $data['email'] ?? null;
        if (!$emailAddress) {
            throw new BadRequestException('Email is required');
        }
        $password = $data['password'] ?? null;
        if (!$password) {
            throw new BadRequestException('Password is required');
        }
        $user = $this->Users->getUserByEmail($emailAddress);
        if (!$user) {
            throw new BadRequestException('Email address does not exist');
        }
        ResetPasswordCode::assertValidFor($user, $code);
        $user->password = $password;
        $this->Users->saveOrFail($user);
        ResetPasswordCode::invalidateFor($user);

        $this->return = $user;
    }
}
