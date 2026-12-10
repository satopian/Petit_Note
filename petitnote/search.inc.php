<?php
//Petit Note (c)さとぴあ @satopian 2021-2026 MIT License
//https://paintbbs.sakura.ne.jp/

$search_inc_ver = 20261129;
class processsearch
{

	private static bool $imgsearch; // `true` か `false` を保持する
	private static int $page;       // `ページ番号 (整数)` を保持する
	private static string $q;       // `検索キーワード (文字列)` を保持する
	private static int $radio;      // `検索オプション (整数)` を保持する

	private static function init(): void
	{

		self::validateQueryParameters();

		self::$imgsearch = (bool)filter_input_data('GET', 'imgsearch', FILTER_VALIDATE_BOOLEAN);
		self::$page = (int)filter_input_data('GET', 'page', FILTER_VALIDATE_INT);
		self::$q = (string)filter_input_data('GET', 'q');
		self::$radio = (int)filter_input_data('GET', 'radio', FILTER_VALIDATE_INT);
		
	}

	//検索画面
	public static function search(): void
	{

		global $home, $skindir;
		global $boardname, $petit_ver, $petit_lot, $set_nsfw, $en, $mark_sensitive_image;
		global $search_images_pagedef, $search_comments_pagedef;

		aikotoba_required_to_view();
		set_page_context_to_session();

		self::init();
		$imgsearch = self::$imgsearch;
		$page = self::$page;
		$q = self::$q;
		$radio = self::$radio;

		$page = $page < 0 ? 0 : $page;
		$q = rawurldecode($q);
		$q_len = strlen((string)$q);
		$q = 1000 < $q_len ? "" : $q;

		//画像検索の時の1ページあたりの表示件数
		$search_images_pagedef = $search_images_pagedef ?? 60;
		//通常検索の時の1ページあたりの表示件数
		$search_comments_pagedef = $search_comments_pagedef ?? 30;

		if ($imgsearch) {
			$pagedef = $search_images_pagedef; //画像検索の時の1ページあたりの表示件数
		} else {
			$pagedef = $search_comments_pagedef; //通常検索の時の1ページあたりの表示件数
		}
		//検索結果の配列を取得
		$arr = self::create_search_array();
		krsort($arr);
		//検索結果の出力
		$j = 0;
		$out = [];
		if (!empty($arr)) {
			//ページ番号から1ページ分をとりだす
			$articles = array_slice($arr, (int)$page, $pagedef, false);
			$articles = array_values($articles); //php5.6 32bit 対応

			$txt_search = !$imgsearch ? ['search' => true] : []; //本文の検索の時にtrue
			foreach ($articles as $i => $line) {

				$out[0][$i] = create_res($line, (['catalog' => true] + $txt_search)); //$lineから、情報を取り出す

				// マークダウン
				$pattern = "{\[((?:[^\[\]\\\\]|\\\\.)+?)\]\((https?://[^\s\)]+)\)}";
				$com = preg_replace_callback($pattern, function ($matches) {
					// エスケープされたバックスラッシュを特定の文字だけ解除
					return str_replace(['\\[', '\\]', '\\(', '\\)'], ['[', ']', '(', ')'], $matches[1]);
				}, $out[0][$i]['com']);

				$com = h(strip_tags($com));
				$com = mb_strcut($com, 0, 180);
				$out[0][$i]['com'] = $com;

				$j = $page + $i + 1; //表示件数

				unset($articles[$i]);

				}
		}

		if ($imgsearch) {
			$img_or_com = $en ? 'Images' : 'イラスト';
			$mai_or_ken = $en ? ' ' : '枚';
		} else {
			$img_or_com = $en ? 'Comments' : 'コメント';
			$mai_or_ken = $en ? ' ' : '件';
		}
		$imgsearch = (bool)$imgsearch;

		//ラジオボタンのチェック
		$radio_chk1 = false; //作者名
		$radio_chk2 = false; //完全一致
		$radio_chk3 = false; //本文題名	

		switch ($radio) {
			case 0:
				$radio_chk1 = true;
				break;
			case 1:
				$radio_chk1 = true;
				break;
			case 2:
				$radio_chk2 = true;
				break;
			case 3:
				$radio_chk3 = true;
				break;
		}

		$page = (int)$page;
		$en_q = h(rawurlencode($q));
		$q = h($q);

		$pageno = 0;
		if ($j && $page >= 2) {
			$pageno = ($page + 1) . '-' . $j . $mai_or_ken;
		} else {
			$pageno = $j . $mai_or_ken;
		}
		if ($q !== '' && $radio === 3) {
			$result_subject = ($en ? $img_or_com . ' of ' . $q : $q . "の"); //h2タグに入る
		} elseif ($q !== '') {
			$result_subject = $en ? 'Posts by ' . $q : $q . 'さんの';
		} else {
			$result_subject = $en ? 'Recent ' . $pageno . ' Posts' : $boardname . 'に投稿された最新の';
			$pageno = $en ? '' : $pageno;
		}

		$count_alllog = count($arr); //配列の数
		$countarr = $count_alllog; //古いテンプレート互換

		//ページング
		[$start_page, $end_page] = calc_pagination_range($page, $pagedef);
		[$prev,$next]=get_prev_next_pages($page,$pagedef,$count_alllog);

		//最終更新日時を取得
		$postedtime = '';
		$lastmodified = '';
		if (!empty($arr)) {

			$time = key($arr);
			$postedtime = microtime2time($time);
			$lastmodified = date("Y/m/d G:i", (int)$postedtime);
		}

		unset($arr);
		unset($no, $sub, $name, $verified, $com, $url, $imgfile, $w, $h, $thumbnail, $painttime, $log_img_hash, $tool, $pchext, $time, $first_posted_time, $host, $userid, $hash, $oya);

		$admindel = admindel_valid();
		$nsfwc = (bool)filter_input_data('COOKIE', 'nsfwc', FILTER_VALIDATE_BOOLEAN);
		$set_nsfw_show_hide = (bool)filter_input_data('COOKIE', 'p_n_set_nsfw_show_hide', FILTER_VALIDATE_BOOLEAN);

		$csp_nonce = csp_nonce();

		$admin_pass = null;
		//HTML出力
		$templete = 'search.html';
		include __DIR__ . '/' . $skindir . $templete;
		exit();
	}
	//検索結果の配列を取得
	private static function create_search_array(): array
	{
		global $max_search, $search_images_pagedef, $search_comments_pagedef,$root_url;

		self::init();
		$imgsearch = self::$imgsearch;
		$q = self::$q;
		$radio = self::$radio;

		//検索可能最大数
		$max_search = $max_search ?? 300;

		$q = rawurldecode($q);
		$q_len = strlen((string)$q);
		$q = 1000 < $q_len ? "" : $q;
		$check_q = self::create_formatted_text_for_search($q);


		//ログの読み込み
		$arr = [];

		session_sta();

		$cache_file = __DIR__ . '/template/cache/index_cache.json';

		// キャッシュのタイムスタンプ取得
		$cache_last_modified = is_file($cache_file) ? filemtime($cache_file) : 0;
		// キャッシュが更新されていたらSESSIONクリア
		if (
			!$cache_last_modified || //キャッシュがない
			$cache_last_modified > ($_SESSION['search_start_time'] ?? 0)
		) { //キャッシュが更新されている
			unset($_SESSION['search_result']); //検索結果のキャッシュをクリア
		}
		//同じ検索条件での検索結果をキャッシュする
		if (
			isset($_SESSION['imgsearch']) && $_SESSION['imgsearch'] === $imgsearch
			&& isset($_SESSION['search_q']) && $_SESSION['search_q'] === $q
			&& isset($_SESSION['search_radio']) && $_SESSION['search_radio'] === $radio
			&& isset($_SESSION['root_url']) && $_SESSION['root_url'] === $root_url
		) {
			$arr = $_SESSION['search_result'] ?? [];
		}
		//検索条件をセッションに保存	
		$_SESSION['imgsearch'] = $imgsearch;
		$_SESSION['search_q'] = $q;
		$_SESSION['search_radio'] = $radio;
		$_SESSION['search_start_time'] = time();
		$_SESSION['root_url'] = $root_url;

		if (!empty($arr) && is_array($arr)) {
			return $arr; //SESSIONにキャッシュした配列を返す
		}
		$i = 0;
		$j = 0;
		$fp = openFile(LOG_DIR . "alllog.log", "r");
		while ($log = fgets($fp)) {
			if (!trim($log)) {
				continue;
			}
			[$resno] = explode("\t", $log, 2);
			$resno = basename($resno);
			//個別スレッドのループ
			if (!is_file(LOG_DIR . "{$resno}.log")) {
				continue;
			}
			$rp = openFile(LOG_DIR . "{$resno}.log", "r");
			while ($line = fgets($rp)) {

				$lines = explode("\t", $line);
				//ホスト名とパスワードハッシュは含めない
				[$no, $sub, $name, $verified, $com, $url, $imgfile, $w, $h, $thumbnail, $painttime, $log_img_hash, $tool, $pchext, $time, $first_posted_time,, $userid,, $oya] = $lines;

				if ($oya === 'oya' && is_oya_row_blank([$name,$com,$url,$imgfile,$userid])) { //この記事はありませんの時は表示しない
					continue;
				}
				$continue_to_search = true;
				if ($imgsearch) { //画像検索の場合
					$continue_to_search = (bool)$imgfile; //画像があったら
				}
				$s_name ="";
				$s_sub = "";
				$s_com = "";
				if ($continue_to_search) {
					if ($radio === 1 || $radio === 2 || $radio === 0) {
						$s_name = self::create_formatted_text_for_search($name);
					} else {
						$s_sub = self::create_formatted_text_for_search($sub);
						$s_com = self::create_formatted_text_for_search($com);
					}

					//ログとクエリを照合
					if (
						$check_q === '' || //空白なら
						$check_q !== '' && $radio === 3 && strpos($s_com, $check_q) !== false || //本文を検索
						$check_q !== '' && $radio === 3 && strpos($s_sub, $check_q) !== false || //題名を検索
						$check_q !== '' && ($radio === 1 || $radio === 0) && strpos($s_name, $check_q) === 0 || //作者名が含まれる
						$check_q !== '' && ($radio === 2 && $s_name === $check_q) //作者名完全一致
					) {
						$arr[$time] = $lines;
						++$i;
						if ($i >= $max_search && $j > 10) {
							break 2;
						} //1掲示板あたりの最大検索数 最低でも10スレッド分は取得
					}
				}
			}
			closeFile($rp);
			if ($j >= 10000) {
				break;
			} //1掲示板あたりの最大行数
			++$j;
		}
		closeFile($fp);

		$_SESSION['search_result'] = $arr;
		return $arr;
	}
	//検索文字列をフォーマット
	private static function create_formatted_text_for_search(?string $str): string
	{

		$s_str = mb_convert_kana($str, 'rn', 'UTF-8'); //全角英数を半角に
		$s_str = str_replace([" ", "　"], "", $s_str);
		$s_str = str_replace("〜", "～", $s_str); //波ダッシュを全角チルダに
		$s_str = strtolower($s_str); //小文字に

		return $s_str;
	}
/**
 * 不正なクエリパラメータの時は 403 Forbiddenを返す
 * @return void
 */
	private static function validateQueryParameters(): void{

		$gets=filter_input_array(INPUT_GET) ?? [];
		// 許可リストをキーにした配列を作成
		$allowed_keys = array_fill_keys(['mode', 'radio', 'imgsearch', 'q','page'], true);
		// 不正なキーを抽出
		$invalid_keys = array_diff_key($gets, $allowed_keys);

		$page=filter_input_data('GET','page',FILTER_VALIDATE_INT);
		$radio=filter_input_data('GET','radio',FILTER_VALIDATE_INT);
		$imgsearch=filter_input_data('GET','imgsearch');
		$imagSearchOptions =["on","off"];
		$isAllowedOption = in_array($imgsearch,$imagSearchOptions);

		//フィルタが失敗した時はfalse
		if(
			!empty($invalid_keys)||
			$page===false||
			$radio===false||
			!in_array($radio ,[0,1,2,3]) || 
			$imgsearch && $isAllowedOption===false
		)
		{
			header("HTTP/1.1 403 Forbidden");
			exit();
		}
	}
}
