<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2025 Nikolaos Sagiadinos <garlic@saghiadinos.de>
 This file is part of the garlic-hub source code

 This program is free software: you can redistribute it and/or modify
 it under the terms of the GNU Affero General Public License, version 3,
 as published by the Free Software Foundation.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 GNU Affero General Public License for more details.

 You should have received a copy of the GNU Affero General Public License
 along with this program.  If not, see <http://www.gnu.org/licenses/>.
*/
declare(strict_types=1);

namespace Tests\Unit\Modules\Auth;

use App\Framework\Exceptions\AuthException;
use App\Framework\Http\ClientIp;
use App\Modules\Auth\AuthService;
use App\Modules\Auth\AutoLoginService;
use App\Modules\Auth\LoginThrottle;
use App\Shared\Audit\AuditAction;
use App\Shared\Audit\AuditLog;
use App\Shared\User\TwoFactor\TwoFactorService;
use App\Shared\User\UserEntity;
use App\Shared\User\UsersService;
use App\Shared\User\UserStatus;
use Doctrine\DBAL\Exception\InvalidArgumentException as DbalException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The decisions of the service, all others are mocked. Nothing here hashes a password, so the tests are fast:
 * the login with password and the work with the real LoginThrottle are tested in
 * tests/Integration/Modules/Auth/Services/AuthServiceTest.
 */
class AuthServiceTest extends TestCase
{
	private const string IP = '10.0.0.1';

	private ?string $remoteAddress;

	protected function setUp(): void
	{
		parent::setUp();
		$this->remoteAddress    = $_SERVER['REMOTE_ADDR'] ?? null;
		$_SERVER['REMOTE_ADDR'] = self::IP;
	}

	protected function tearDown(): void
	{
		if ($this->remoteAddress === null)
			unset($_SERVER['REMOTE_ADDR']);
		else
			$_SERVER['REMOTE_ADDR'] = $this->remoteAddress;

		parent::tearDown();
	}

	private function service(?UsersService $users = null, ?AutoLoginService $autoLogin = null, ?LoginThrottle $throttle = null, ?AuditLog $auditLog = null, ?TwoFactorService $twoFactor = null): AuthService
	{
		return new AuthService(
			$users ?? $this->createStub(UsersService::class),
			$autoLogin ?? $this->createStub(AutoLoginService::class),
			new NullLogger(),
			$throttle ?? $this->createStub(LoginThrottle::class),
			$auditLog ?? $this->createStub(AuditLog::class),
			$twoFactor ?? $this->createStub(TwoFactorService::class),
			new ClientIp('', new NullLogger())
		);
	}

	/**
	 * @param array<string,mixed> $main
	 */
	private function usersWith(array $main): UsersService
	{
		$users = $this->createStub(UsersService::class);
		$users->method('getUserById')->willReturn($this->entity($main));

		return $users;
	}

	/**
	 * @param array<string,mixed> $main
	 */
	private function entity(array $main = []): UserEntity
	{
		return new UserEntity($main + ['UID' => 1, 'status' => UserStatus::REGISTERED->value, 'username' => 'user', 'locale' => 'en_US'], [], [], [], []);
	}

	/**
	 * @return array<string,array{int,string}>
	 */
	public static function refusedStatusProvider(): array
	{
		return [
			'deleted'      => [UserStatus::DELETED->value, 'login//account_deleted'],
			'locked'       => [UserStatus::BLOCKED->value, 'login//account_locked'],
			'not verified' => [UserStatus::NOT_VERIFIED->value, 'login//account_inactive'],
		];
	}

	/**
	 * @throws \Exception
	 */
	#[Group('units')]
	public function testABlockedLoginIsNeitherCheckedNorAudited(): void
	{
		$throttle = $this->createMock(LoginThrottle::class);
		$throttle->expects($this->once())->method('attempt')->with('user@example.com', self::IP)->willReturn(false);
		$throttle->expects($this->never())->method('succeeded');
		$auditLog = $this->createMock(AuditLog::class);
		$auditLog->expects($this->never())->method('record');
		$service = $this->service(throttle: $throttle, auditLog: $auditLog);

		static::assertNull($service->login('user@example.com', 'any'));
		static::assertSame('Too many failed login attempts. Please try again later.', $service->getErrorMessage());
	}

	/**
	 * @throws \Exception
	 */
	#[Group('units')]
	public function testTheSecondFactorIsNeededWhenTheUserTurnedItOn(): void
	{
		$twoFactor = $this->createStub(TwoFactorService::class);
		$twoFactor->method('isEnabled')->willReturnCallback(static fn(int $UID): bool => $UID === 1);
		$service = $this->service(twoFactor: $twoFactor);

		static::assertTrue($service->needsSecondFactor(1));
		static::assertFalse($service->needsSecondFactor(2));
	}

	/**
	 * @throws \Exception
	 */
	#[Group('units')]
	public function testAValidCodeGivesTheUserAndFreesTheAttempt(): void
	{
		$throttle = $this->createMock(LoginThrottle::class);
		$throttle->expects($this->once())->method('attemptSecondFactor')->with(1, self::IP)->willReturn(1);
		$throttle->expects($this->once())->method('succeededSecondFactor')->with(1, self::IP);
		$twoFactor = $this->createMock(TwoFactorService::class);
		$twoFactor->expects($this->once())->method('verify')->with(1, '123456')->willReturn(true);
		$auditLog = $this->createMock(AuditLog::class);
		$auditLog->expects($this->never())->method('record');
		$service = $this->service($this->usersWith([]), throttle: $throttle, auditLog: $auditLog, twoFactor: $twoFactor);

		static::assertSame(1, $service->loginWithSecondFactor(1, '123456')?->getMain()['UID']);
		static::assertSame('', $service->getErrorMessage());
	}

	/**
	 * A code which is not checked tells nobody whether it was right.
	 *
	 * @throws \Exception
	 */
	#[Group('units')]
	public function testABlockedSecondFactorDoesNotCheckTheCode(): void
	{
		$throttle = $this->createStub(LoginThrottle::class);
		$throttle->method('attemptSecondFactor')->willReturn(0);
		$twoFactor = $this->createMock(TwoFactorService::class);
		$twoFactor->expects($this->never())->method('verify');
		$service = $this->service(throttle: $throttle, twoFactor: $twoFactor);

		static::assertNull($service->loginWithSecondFactor(1, '123456'));
		static::assertSame('two_factor_blocked', $service->getErrorMessage());
	}

	/**
	 * @return array<string,array{bool,string}>
	 */
	public static function wrongCodeProvider(): array
	{
		return [
			'more attempts are left' => [false, 'two_factor_wrong'],
			'it was the last one'    => [true, 'two_factor_blocked'],
		];
	}

	/**
	 * @throws \Exception
	 */
	#[Group('units')]
	#[DataProvider('wrongCodeProvider')]
	public function testAWrongCodeTellsWhetherTheUserIsBlockedNow(bool $blocked, string $error): void
	{
		$throttle = $this->createMock(LoginThrottle::class);
		$throttle->method('attemptSecondFactor')->willReturn(1);
		$throttle->method('isSecondFactorBlocked')->willReturn($blocked);
		$throttle->expects($this->never())->method('succeededSecondFactor');
		$auditLog = $this->createMock(AuditLog::class);
		$auditLog->expects($this->once())->method('record')->with(0, 'auth', AuditAction::TWO_FACTOR_FAILED, null, 1, ['ip_address' => self::IP]);
		$service = $this->service(throttle: $throttle, auditLog: $auditLog);

		static::assertNull($service->loginWithSecondFactor(1, '000000'));
		static::assertSame($error, $service->getErrorMessage());
	}

	/**
	 * @throws \Exception
	 */
	#[Group('units')]
	public function testAnAuditLogWhichFailsDoesNotTurnAWrongCodeIntoAnError(): void
	{
		$throttle = $this->createStub(LoginThrottle::class);
		$throttle->method('attemptSecondFactor')->willReturn(1);
		$auditLog = $this->createStub(AuditLog::class);
		$auditLog->method('record')->willThrowException(new DbalException('database is locked'));
		$service = $this->service(throttle: $throttle, auditLog: $auditLog);

		static::assertNull($service->loginWithSecondFactor(1, '000000'));
		static::assertSame('two_factor_wrong', $service->getErrorMessage());
	}

	/**
	 * An admin may have blocked the user between the password and the code.
	 *
	 * @throws \Exception
	 */
	#[Group('units')]
	#[DataProvider('refusedStatusProvider')]
	public function testAValidCodeDoesNotLetARefusedUserIn(int $status, string $error): void
	{
		$throttle = $this->createStub(LoginThrottle::class);
		$throttle->method('attemptSecondFactor')->willReturn(1);
		$twoFactor = $this->createStub(TwoFactorService::class);
		$twoFactor->method('verify')->willReturn(true);
		$service = $this->service($this->usersWith(['status' => $status]), throttle: $throttle, twoFactor: $twoFactor);

		static::assertNull($service->loginWithSecondFactor(1, '123456'));
		static::assertSame($error, $service->getErrorMessage());
	}

	/**
	 * @throws \Exception
	 */
	#[Group('units')]
	#[DataProvider('refusedStatusProvider')]
	public function testTheSsoLoginDoesNotLetARefusedUserIn(int $status, string $error): void
	{
		$service = $this->service($this->usersWith(['status' => $status]));

		static::assertNull($service->loginBySso(1));
		static::assertSame($error, $service->getErrorMessage());
	}

	/**
	 * @throws \Exception
	 */
	#[Group('units')]
	public function testTheLoginByCookieUsesItsTokenAndUpdatesTheStatistics(): void
	{
		$autoLogin = $this->createMock(AutoLoginService::class);
		$autoLogin->method('loadTokenFromCookie')->willReturn('token');
		$autoLogin->expects($this->once())->method('loginSilent')->with('token')->willReturn(1);
		$users = $this->createMock(UsersService::class);
		$users->method('getUserById')->willReturn($this->entity());
		$users->expects($this->once())->method('updateUserStats')->with(1);

		static::assertNotNull($this->service($users, $autoLogin)->loginByCookie());
	}

	/**
	 * @throws \Exception
	 */
	#[Group('units')]
	public function testARefusedLoginByCookieDoesNotUpdateTheStatistics(): void
	{
		$autoLogin = $this->createStub(AutoLoginService::class);
		$autoLogin->method('loadTokenFromCookie')->willReturn('token');
		$autoLogin->method('loginSilent')->willReturn(1);
		$users = $this->createMock(UsersService::class);
		$users->method('getUserById')->willReturn($this->entity(['status' => UserStatus::BLOCKED->value]));
		$users->expects($this->never())->method('updateUserStats');

		static::assertNull($this->service($users, $autoLogin)->loginByCookie());
	}

	/**
	 * A token which is refused forgets the cookie, but a database error keeps it: the next request may work.
	 *
	 * @throws \Exception
	 */
	#[Group('units')]
	public function testARefusedTokenForgetsTheCookie(): void
	{
		$autoLogin = $this->createMock(AutoLoginService::class);
		$autoLogin->method('loadTokenFromCookie')->willReturn('token');
		$autoLogin->method('loginSilent')->willThrowException(new AuthException('Token is unknown.'));
		$autoLogin->expects($this->once())->method('forgetCookie');
		$service = $this->service(autoLogin: $autoLogin);

		static::assertNull($service->loginByCookie());
		static::assertSame('Token is unknown.', $service->getErrorMessage());
	}

	/**
	 * @throws \Exception
	 */
	#[Group('units')]
	public function testADatabaseErrorKeepsTheCookie(): void
	{
		$autoLogin = $this->createMock(AutoLoginService::class);
		$autoLogin->method('loadTokenFromCookie')->willReturn('token');
		$autoLogin->method('loginSilent')->willThrowException(new DbalException('database is locked'));
		$autoLogin->expects($this->never())->method('forgetCookie');
		$autoLogin->expects($this->never())->method('removeAutoLogin');

		$this->expectException(DbalException::class);
		$this->service(autoLogin: $autoLogin)->loginByCookie();
	}

	/**
	 * @throws \Exception
	 */
	#[Group('units')]
	public function testTheAutologinIsCreatedForTheUser(): void
	{
		$autoLogin = $this->createMock(AutoLoginService::class);
		$autoLogin->expects($this->once())->method('createAutologinCookie')->with(7);

		$this->service(autoLogin: $autoLogin)->createAutologin(7);
	}

	/**
	 * @throws \Exception
	 */
	#[Group('units')]
	public function testTheLogoutInvalidatesTheCacheAndRemovesTheAutologin(): void
	{
		$users = $this->createMock(UsersService::class);
		$users->expects($this->once())->method('invalidateCache')->with(7);
		$autoLogin = $this->createMock(AutoLoginService::class);
		$autoLogin->expects($this->once())->method('removeAutoLogin');

		$this->service($users, $autoLogin)->logout(['UID' => 7, 'username' => 'user']);
	}

	/**
	 * @return array<string,array{array<string,mixed>,?string,bool}> the user, the password change the session knows, active
	 */
	public static function sessionProvider(): array
	{
		return [
			'password never changed'       => [[], null, true],
			'same password'                => [['last_password_change' => '2026-12-01 10:00:00'], '2026-12-01 10:00:00', true],
			'password changed since login' => [['last_password_change' => '2026-12-02 10:00:00'], '2026-12-01 10:00:00', false],
			'first change since login'     => [['last_password_change' => '2026-12-02 10:00:00'], null, false],
			'no status'                    => [['status' => null], null, false],
		];
	}

	/**
	 * @param array<string,mixed> $main
	 * @throws \Exception
	 */
	#[Group('units')]
	#[DataProvider('sessionProvider')]
	public function testASessionEndsWithAPasswordChange(array $main, ?string $passwordChangeOfSession, bool $active): void
	{
		static::assertSame($active, $this->service($this->usersWith($main))->isUserActive(1, $passwordChangeOfSession));
	}
}
