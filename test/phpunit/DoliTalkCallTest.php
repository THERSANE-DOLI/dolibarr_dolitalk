<?php
/* Copyright (C) 2026		John BOTELLA
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    test/phpunit/DoliTalkCallTest.php
 * \ingroup dolitalk
 * \brief   Lot T8: calls by a video service plugged in (Jitsi Meet)
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}
/**
 * Tests of the calls
 */
class DoliTalkCallTest extends DoliTalkTestCase
{
	/** @var User[] ma, mb: messaging */
	protected $m = array();

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		global $conf;

		parent::setUp();
		// The calls start from « no service » (the test database may have one set)
		foreach (array('TALK_CALL_PROVIDER', 'TALK_JITSI_URL', 'TALK_JITSI_APPID', 'TALK_JITSI_SECRET') as $c) {
			unset($conf->global->$c);
		}
		foreach (array('ma', 'mb') as $k) {
			$this->m[$k] = $this->makeUser($k, array('messaging'));
		}
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		foreach (array('TALK_CALL_PROVIDER', 'TALK_JITSI_URL', 'TALK_JITSI_APPID', 'TALK_JITSI_SECRET') as $k) {
			unset($conf->global->$k);
		}
		$this->db->query("DELETE FROM ".$this->db->prefix()."talk_call WHERE fk_user IN (SELECT rowid FROM ".$this->db->prefix()."user WHERE login LIKE 'dttest%')");
		parent::tearDown();
	}

	/**
	 * @return object Direct conversation of ma and mb
	 */
	protected function direct()
	{
		$conv = new DoliTalkConversation($this->db);
		$cid = $conv->directFor($this->m['ma'], (int) $this->m['mb']->id);

		return $conv->forUser($this->m['ma'], $cid);
	}

	/**
	 * @return void
	 */
	public function testNoServiceByDefault()
	{
		global $conf;

		$this->assertNull(DoliTalkCall::provider());
		$calls = new DoliTalkCall($this->db);
		$this->assertSame(-1, $calls->start($this->m['ma'], $this->direct(), true));
		$this->assertSame('no_provider', $calls->error);
		// Chosen but without an https address: not ready
		$conf->global->TALK_CALL_PROVIDER = 'jitsi';
		$conf->global->TALK_JITSI_URL = 'http://meet.example.com';
		$this->assertNull(DoliTalkCall::provider());
		$this->assertArrayHasKey('jitsi', DoliTalkCall::providers());
	}

	/**
	 * @return void
	 */
	public function testCallMessageAndJoin()
	{
		global $conf;

		$conf->global->TALK_CALL_PROVIDER = 'jitsi';
		$conf->global->TALK_JITSI_URL = 'https://meet.example.com/';
		$calls = new DoliTalkCall($this->db);
		$d = $this->direct();
		$mid = $calls->start($this->m['ma'], $d, true);
		$this->assertGreaterThan(0, $mid);
		// A message of the conversation, with its call
		$msg = new DoliTalkMessage($this->db);
		$list = $msg->listing((int) $d->rowid, 0, 0, $mid);
		$call = $list['messages'][0]['call'];
		$this->assertTrue($call['video']);
		$this->assertTrue($call['active']);
		$this->assertTrue((new DoliTalkConversation($this->db))->summary($this->m['mb'])[0]['last']['call']);
		// The address of each user: the room, his name; voice only for a voice call
		$url = $calls->joinUrl($this->m['mb'], $d, $call['id']);
		$this->assertMatchesRegularExpression('#^https://meet\.example\.com/DoliTalk[A-Za-z0-9]{20}\#userInfo\.displayName=#', $url);
		$this->assertStringContainsString(rawurlencode(json_encode($this->m['mb']->getFullName($GLOBALS['langs']))), $url);
		$this->assertStringNotContainsString('startAudioOnly', $url);
		$room = (string) $this->db->getRow("SELECT room FROM ".$this->db->prefix()."talk_call WHERE rowid = ".((int) $call['id']))->room;
		$voice = $calls->start($this->m['mb'], $d, false);
		$vcall = $msg->listing((int) $d->rowid, 0, 0, $voice)['messages'][0]['call'];
		$vurl = $calls->joinUrl($this->m['ma'], $d, $vcall['id']);
		$this->assertStringContainsString('config.startAudioOnly=true', $vurl);
		// A new room each time, never made of the conversation
		$this->assertStringNotContainsString($room, $vurl);
		$this->assertStringNotContainsString((string) $d->rowid, substr($room, 8));
		// Ended after the active time
		$this->assertSame('', $calls->joinUrl($this->m['mb'], $d, $call['id'], dol_now() + DoliTalkCall::ACTIVE_SECONDS + 1));
		$this->assertSame('ended', $calls->error);
		// The call of another conversation: not found
		$other = (new DoliTalkConversation($this->db))->directFor($this->m['ma'], (int) $this->users['a']->id);
		$this->assertSame('', $calls->joinUrl($this->m['ma'], (object) array('rowid' => $other), $call['id']));
		// Never in the thread of a card, nor in an archived group
		$this->assertSame(-1, $calls->start($this->users['a'], $this->thread(), true));
		$this->assertSame(-1, $calls->start($this->m['ma'], (object) array('rowid' => (int) $d->rowid, 'type' => 'group', 'archived' => 1), true));
	}

	/**
	 * @return void
	 */
	public function testSignedTokenOfJitsi()
	{
		global $conf;

		$conf->global->TALK_CALL_PROVIDER = 'jitsi';
		$conf->global->TALK_JITSI_URL = 'https://meet.example.com';
		$conf->global->TALK_JITSI_APPID = 'dolibarr';
		$conf->global->TALK_JITSI_SECRET = dolEncrypt('s3cret-of-the-test');
		$calls = new DoliTalkCall($this->db);
		$d = $this->direct();
		$mid = $calls->start($this->m['ma'], $d, true);
		$call = (new DoliTalkMessage($this->db))->listing((int) $d->rowid, 0, 0, $mid)['messages'][0]['call'];
		$url = $calls->joinUrl($this->m['mb'], $d, $call['id']);
		$this->assertMatchesRegularExpression('#\?jwt=([\w-]+)\.([\w-]+)\.([\w-]+)\##', $url);
		preg_match('#\?jwt=([\w-]+)\.([\w-]+)\.([\w-]+)\##', $url, $m);
		$dec = function ($x) {
			return base64_decode(strtr($x, '-_', '+/').str_repeat('=', (4 - strlen($x) % 4) % 4));
		};
		// Signed with the secret, never put in the address
		$this->assertSame($dec($m[3]), hash_hmac('sha256', $m[1].'.'.$m[2], 's3cret-of-the-test', true));
		$this->assertStringNotContainsString('s3cret', $url);
		$claims = json_decode($dec($m[2]), true);
		$this->assertSame('jitsi', $claims['aud']);
		$this->assertSame('dolibarr', $claims['iss']);
		$this->assertSame('meet.example.com', $claims['sub']);
		$this->assertMatchesRegularExpression('/^DoliTalk[A-Za-z0-9]{20}$/', $claims['room']);
		$this->assertSame((string) $this->m['mb']->id, $claims['context']['user']['id']);
		$this->assertLessThanOrEqual(dol_now() + DoliTalkCall::ACTIVE_SECONDS, $claims['exp']);
	}
}
