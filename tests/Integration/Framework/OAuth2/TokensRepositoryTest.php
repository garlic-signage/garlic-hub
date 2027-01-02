<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2026 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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

namespace Tests\Integration\Framework\OAuth2;

use App\Framework\Exceptions\FrameworkException;
use App\Framework\OAuth2\AccessTokenEntity;
use App\Framework\OAuth2\AuthCodeEntity;
use App\Framework\OAuth2\ClientEntity;
use App\Framework\OAuth2\RefreshTokenEntity;
use App\Framework\OAuth2\ScopeEntity;
use App\Framework\OAuth2\TokensRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use PHPUnit\Framework\Attributes\Group;
use Tests\Integration\Support\RepositoryTestCase;

/**
 * The codes and tokens of OAuth2 share one table. Users: see auth/users.sql.
 */
#[Group('db')]
class TokensRepositoryTest extends RepositoryTestCase
{
	private TokensRepository $repository;
	private ClientEntity $client;

	protected function setUp(): void
	{
		parent::setUp();
		$this->loadFixture('auth/users.sql');
		$this->repository = new TokensRepository($this->connection);
		$this->client     = new ClientEntity(['client_id' => 'my-client', 'redirect_uri' => 'https://example.com/callback', 'client_name' => 'My client']);
	}

	/**
	 * @param non-empty-string $token
	 */
	private function authCode(string $token): AuthCodeEntity
	{
		$code = new AuthCodeEntity();
		$code->setIdentifier($token);
		$code->setClient($this->client);
		$code->setUserIdentifier('10');
		$code->setRedirectUri('https://example.com/callback');
		$code->addScope(new ScopeEntity());
		$code->setExpiryDateTime(new DateTimeImmutable('2030-01-02 03:04:05'));

		return $code;
	}

	/**
	 * @param non-empty-string $token
	 * @throws FrameworkException
	 */
	private function accessToken(string $token): AccessTokenEntity
	{
		$accessToken = $this->repository->getNewToken($this->client, [], '10');
		static::assertInstanceOf(AccessTokenEntity::class, $accessToken);
		$accessToken->setIdentifier($token);
		$accessToken->setExpiryDateTime(new DateTimeImmutable('2030-01-02 03:04:05'));

		return $accessToken;
	}

	/**
	 * It is valid for a longer time than its access token.
	 *
	 * @param non-empty-string $token
	 * @throws FrameworkException
	 */
	private function refreshToken(string $token): RefreshTokenEntity
	{
		$refreshToken = new RefreshTokenEntity();
		$refreshToken->setIdentifier($token);
		$refreshToken->setAccessToken($this->accessToken('access-of-' . $token));
		$refreshToken->setExpiryDateTime(new DateTimeImmutable('2030-02-03 04:05:06'));

		return $refreshToken;
	}

	/**
	 * @param array<string,mixed> $expected
	 * @throws Exception
	 */
	private function assertStored(array $expected): void
	{
		$rows = $this->connection->fetchAllAssociative('SELECT * FROM oauth2_credentials');
		static::assertCount(1, $rows);
		static::assertEqualsWithDelta(time(), strtotime((string) $rows[0]['created_at']), 5);
		unset($rows[0]['id'], $rows[0]['created_at']);

		static::assertEquals($expected + ['client_id' => 'my-client', 'UID' => 10, 'scopes' => new ScopeEntity()->getIdentifier(), 'revoked' => 0], $rows[0]);
	}

	/**
	 * @throws FrameworkException
	 */
	public function testANewTokenBelongsToTheClientAndTheUser(): void
	{
		$token = $this->repository->getNewToken($this->client, [], '10');

		static::assertSame($this->client, $token->getClient());
		static::assertSame('10', $token->getUserIdentifier());
		static::assertEquals([new ScopeEntity()], $token->getScopes());
	}

	public function testANewTokenNeedsAUser(): void
	{
		$this->expectException(FrameworkException::class);
		$this->repository->getNewToken($this->client, [], '');
	}

	/**
	 * @throws Exception
	 */
	public function testAnAuthCodeIsStored(): void
	{
		$this->repository->persistNewAuthCode($this->authCode('code'));

		$this->assertStored(['type' => 'auth_code', 'token' => 'code', 'redirect_uri' => 'https://example.com/callback', 'expires_at' => '2030-01-02 03:04:05']);
	}

	/**
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function testAnAccessTokenIsStored(): void
	{
		$this->repository->persistNewAccessToken($this->accessToken('access'));

		$this->assertStored(['type' => 'access_token', 'token' => 'access', 'redirect_uri' => null, 'expires_at' => '2030-01-02 03:04:05']);
	}

	/**
	 * The client and the user are the ones of its access token, the time is its own.
	 *
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function testARefreshTokenIsStored(): void
	{
		$this->repository->persistNewRefreshToken($this->refreshToken('refresh'));

		$this->assertStored(['type' => 'refresh_token', 'token' => 'refresh', 'redirect_uri' => null, 'expires_at' => '2030-02-03 04:05:06']);
	}

	/**
	 * The others of the same type stay valid, no matter which one was stored first.
	 *
	 * @throws Exception
	 */
	public function testOnlyTheGivenAuthCodeIsRevoked(): void
	{
		foreach (['first', 'second', 'third'] as $code)
			$this->repository->persistNewAuthCode($this->authCode($code));

		$this->repository->revokeAuthCode('second');

		static::assertSame([false, true, false], array_map($this->repository->isAuthCodeRevoked(...), ['first', 'second', 'third']));
		static::assertEquals(['second' => 1], $this->revoked());
	}

	/**
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function testOnlyTheGivenAccessTokenIsRevoked(): void
	{
		foreach (['first', 'second', 'third'] as $token)
			$this->repository->persistNewAccessToken($this->accessToken($token));
		$this->repository->persistNewRefreshToken($this->refreshToken('refresh'));

		$this->repository->revokeAccessToken('second');

		static::assertSame([false, true, false], array_map($this->repository->isAccessTokenRevoked(...), ['first', 'second', 'third']));
		static::assertEquals(['second' => 1], $this->revoked());
	}

	/**
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function testOnlyTheGivenRefreshTokenIsRevoked(): void
	{
		foreach (['first', 'second', 'third'] as $token)
			$this->repository->persistNewRefreshToken($this->refreshToken($token));
		$this->repository->persistNewAccessToken($this->accessToken('access'));

		$this->repository->revokeRefreshToken('second');

		static::assertSame([false, true, false], array_map($this->repository->isRefreshTokenRevoked(...), ['first', 'second', 'third']));
		static::assertEquals(['second' => 1], $this->revoked());
	}

	/**
	 * @return array<mixed> token => value of the column
	 * @throws Exception
	 */
	private function revoked(): array
	{
		return $this->connection->fetchAllKeyValue('SELECT token, revoked FROM oauth2_credentials WHERE revoked <> 0');
	}
}
