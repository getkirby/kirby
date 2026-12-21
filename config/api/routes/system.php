<?php

use Kirby\Exception\Exception;
use Kirby\Exception\InvalidArgumentException;

/**
 * System Routes
 */
return [

	[
		'pattern' => 'system',
		'method'  => 'GET',
		'auth'    => false,
		'action'  => function () {
			$system = $this->kirby()->system();
			$model  = $this->resolve($system);

			if ($this->kirby()->user()) {
				return $model->view('panel');
			}

			return match ($system->isOk()) {
				true  => $model->view('login'),
				false => $model->view('troubleshooting')
			};
		}
	],
	[
		'pattern' => 'system/register',
		'method'  => 'POST',
		'action'  => function () {
			$this->validateAreaAccess('system');

			$body = $this->request()->body();

			return $this->kirby()->system()->register(
				$body->string('license'),
				$body->string('email')
			);
		}
	],
	[
		'pattern' => 'system/install',
		'method'  => 'POST',
		'auth'    => false,
		'action'  => function () {
			$system = $this->kirby()->system();
			$auth   = $this->kirby()->auth();

			// csrf token check
			if ($auth->type() === 'session' && $auth->csrf() === false) {
				throw new InvalidArgumentException(key: 'csrf.invalid');
			}

			if ($system->isOk() === false) {
				throw new Exception(
					message: 'The server is not setup correctly'
				);
			}

			if ($system->isInstallable() === false) {
				throw new Exception(
					message: 'The Panel cannot be installed'
				);
			}

			if ($system->isInstalled() === true) {
				throw new Exception(
					message: 'The Panel is already installed'
				);
			}

			// create the first user
			$body  = $this->request()->body();
			$user  = $this->users()->create($body->toArray());
			$token = $user->login($body->string('password', ''));

			return [
				'status' => 'ok',
				'token'  => $token,
				'user'   => $this->resolve($user)->view('auth')->toArray()
			];
		}
	]

];
