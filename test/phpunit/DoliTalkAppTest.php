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
 * \file    test/phpunit/DoliTalkAppTest.php
 * \ingroup dolitalk
 * \brief   Lot T6a: installable application (manifest, icons, script of the page, QR code)
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}
/**
 * Tests of the installable application
 */
class DoliTalkAppTest extends DoliTalkTestCase
{
	/**
	 * @return void
	 */
	public function testManifestAndIcons()
	{
		$root = dirname(__DIR__, 2);
		$m = json_decode((string) file_get_contents($root.'/manifest.json'), true);
		$this->assertIsArray($m);
		// Its own identity and scope: never the ones of Dolibarr
		$this->assertSame('DoliTalk', $m['name']);
		$this->assertSame('./', $m['scope']);
		$this->assertSame('./app.php', $m['start_url']);
		$this->assertSame('standalone', $m['display']);
		foreach ($m['icons'] as $icon) {
			$size = getimagesize($root.'/'.$icon['src']);
			$this->assertSame($icon['sizes'], $size[0].'x'.$size[1]);
		}
		$this->assertFileExists($root.'/sw.js');
		$this->assertFileExists($root.'/img/app-180.png');
	}

	/**
	 * @return void
	 */
	public function testScriptOfTheApplicationPage()
	{
		require_once dirname(__DIR__, 2).'/class/actions_dolitalk.class.php';
		$this->users['a']->addrights(0, 'dolitalk', 'messaging');
		$u = new User($this->db);
		$u->fetch($this->users['a']->id);
		$u->getrights();
		$html = ActionsDoliTalk::clientScripts($this->db, $u, true, true, array('talk.app' => 1));
		$this->assertStringContainsString('"talk.app":1', $html);
		$this->assertStringContainsString('dolitalk\/app.php', $html);
		$this->assertStringContainsString('dolitalk.js?v=', $html);
		// The page of a card: no application mode
		$this->assertStringNotContainsString('"talk.app"', ActionsDoliTalk::clientScripts($this->db, $u, true, true));
	}

	/**
	 * @return void
	 */
	public function testQrCodeCells()
	{
		require_once DOL_DOCUMENT_ROOT.'/includes/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
		$code = new TCPDF2DBarcode(dol_buildpath('/dolitalk/app.php', 2), 'QRCODE,M');
		$cells = $code->getBarcodeArray();
		$this->assertGreaterThanOrEqual(21, (int) $cells['num_cols']);
		$this->assertSame((int) $cells['num_cols'], count($cells['bcode']));
		// The finder pattern of the top left corner
		$this->assertSame(array(1, 1, 1, 1, 1, 1, 1), array_map('intval', array_slice($cells['bcode'][0], 0, 7)));
	}
}
