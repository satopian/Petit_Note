<?php
//Petit Note (c)さとぴあ @satopian 2021-2027 MIT License
//https://paintbbs.sakura.ne.jp/

$save_inc_ver=20270101;
class image_save{

	private int $security_timer;
	private string $imgfile;
	private bool $en;
	/** @var string|int  */
	private $count;
	private ?string $session_usercode; // プロパティとして宣言
	private ?string $tool;
	private ?string $repcode;
	private ?string $stime;
	private ?string $resto;
	private int $timer;
	private ?string $error_type;
	private ?string $hide_animation;
	private int $pmax_w;
	private int $pmax_h;
	
	function __construct(){

		global $security_timer,$pmax_w,$pmax_h;

	// $security_timer=60;	
	$this->security_timer = $security_timer ?? 0;
	//容量違反チェックをする する:1 しない:0
	defined('SIZE_CHECK') or define('SIZE_CHECK', '1');
	//PNG画像データ投稿容量制限KB(chiは含まない)
	defined('PICTURE_MAX_KB') or define('PICTURE_MAX_KB', '40960');//40MBまで
	defined('PSD_MAX_KB') or define('PSD_MAX_KB', '40960');//40MBまで。ただしサーバのPHPの設定によって2MB以下に制限される可能性があります。
	defined('PERMISSION_FOR_LOG') or define('PERMISSION_FOR_LOG', 0600); //config.phpで未定義なら0600
	defined('PERMISSION_FOR_DEST') or define('PERMISSION_FOR_DEST', 0606); //config.phpで未定義なら0606

	if(($_SERVER["REQUEST_METHOD"]) !== "POST"){
		redirect("./");
	}

	$lang = ($http_langs = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')
	? explode( ',', $http_langs )[0] : '';
	$this->en= (stripos($lang,'ja')!==0);

	$this->imgfile = time().substr(microtime(),2,6);	//画像ファイル名
	$this->imgfile = is_file(TEMP_DIR.$this->imgfile.'.png') ? ((time()+1).substr(microtime(),2,6)) : $this->imgfile;
	
	$this->pmax_w= $pmax_w ?? 0;
	$this->pmax_h= $pmax_h ?? 0;
	
	}

	public function save_klecks(): void { 

		$this->error_type="klecks";

		$this->tool = t(filter_input_data('POST', 'tool'));
		$this->repcode = t(filter_input_data('POST', 'repcode'));
		$this->resto = t(filter_input_data('POST', 'resto',FILTER_VALIDATE_INT));
		$this->stime = t(filter_input_data('POST', 'stime',FILTER_VALIDATE_INT));
		$this->hide_animation = t(filter_input_data('POST', 'hide_animation'));

		$this->check_security();
		$this->move_uploaded_image();
		$this->move_uploaded_project_file('psd', 'image/vnd.adobe.photoshop', 'psd');
		$this->move_uploaded_project_file('tgkr', 'application/octet-stream', 'tgkr');

		$this->put_user_dat();

		die("ok");

	}
	public function save_neo(): void {

		$this->error_type="neo";

		$sendheader = (string)filter_input_data('POST','header');

		$sendheader = str_replace("&amp;", "&", $sendheader);
		$this->tool = 'neo';
		
		//拡張ヘッダから情報を取得		
		parse_str($sendheader, $u);
		$this->repcode = isset($u['repcode']) ? t($u['repcode']) : '';
		$this->resto = isset($u['resto']) ? t($u['resto']) : '';
		$this->stime = isset($u['stime']) ? t($u['stime']) : '';
		$this->hide_animation = isset($u['hide_animation']) ? t($u['hide_animation']) : '';

		$this->count = isset($u['count']) ? t($u['count']) : 0;

		$this->check_security();
		$this->move_uploaded_image();
		$this->move_uploaded_project_file('pch', 'application/octet-stream', 'pch');
		$this->put_user_dat();

		die("ok");
	}

	public function save_chickenpaint(): void {

		$this->error_type="chi";
		$this->tool = 'chi';
		$this->repcode = t(filter_input_data('GET', 'repcode'));
		$this->resto = t(filter_input_data('GET', 'resto',FILTER_VALIDATE_INT));
		$this->stime = t(filter_input_data('GET', 'stime',FILTER_VALIDATE_INT));

		$this->check_security();
		$this->move_uploaded_image();
		$this->move_uploaded_project_file('chibifile', 'application/octet-stream', 'chi');
		$this->move_uploaded_project_file('psd', 'image/vnd.adobe.photoshop', 'psd');
		$this->move_uploaded_project_file('swatches', ['application/x-adobe-aco', 'application/octet-stream'], 'aco');
		$this->put_user_dat();

		die("CHIBIOK\n");
	}

	private function check_async_request(): void {
		if(!isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
			$this->error_msg($this->en ? "The post has been rejected." : "拒絶されました。");
		}
	}

	private function check_security(): void {

		$this->check_async_request();

		session_sta();
		$this->session_usercode = $_SESSION['usercode'] ?? "";
		$cookie_usercode = t(filter_input_data('COOKIE', 'usercode'));
		if(!$this->session_usercode || !$cookie_usercode || ($this->session_usercode !== $cookie_usercode)){
			$this->error_msg($this->en ? "User code has been reissued.\nPlease try again." : "ユーザーコードを再発行しました。\n再度投稿してみてください。");
		}

		$sec_fetch_site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
		$same_origin = ($sec_fetch_site === 'same-origin');
		
		if(!isset($_SERVER['HTTP_ORIGIN']) || !isset($_SERVER['HTTP_HOST'])){
			$this->error_msg($this->en ? "Your browser is not supported." : "お使いのブラウザはサポートされていません。");
		}
		if(!$same_origin && (parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST) !== $_SERVER['HTTP_HOST'])){
			$this->error_msg($this->en ? "The post has been rejected." : "拒絶されました。");
		}

		$this->timer=time()-(int)$this->stime;

		if((bool)$this->security_timer && !$this->repcode && !adminpost_valid()  && ((int)$this->timer<(int)$this->security_timer)){

			$psec=(int)$this->security_timer-(int)$this->timer;
			$waiting_time=calcPtime ($psec);
			if($this->en){
				$this->error_msg("Please draw for another {$waiting_time['en']}.");
			}else{
				$this->error_msg("描画時間が短すぎます。あと{$waiting_time['ja']}。");
			}
		}
	}

	private function put_user_dat(): void {

		$time=time();
		$u_ip = get_uip();
		$u_host = $u_ip ? gethostbyaddr($u_ip) : '';
		$u_agent = trim($_SERVER["HTTP_USER_AGENT"]);
		$u_agent = t($u_agent);
		$imgext='.png';
		$this->session_usercode = trim($this->session_usercode);
		$this->repcode = trim($this->repcode);
		$this->stime = trim($this->stime);
		$this->resto = trim($this->resto);
		$this->tool = trim($this->tool);
		$this->hide_animation = isset($this->hide_animation) ? trim($this->hide_animation) : ''; 
		$this->hide_animation = trim($this->hide_animation);
		/* ---------- 投稿者情報記録 ---------- */
		$userdata = "$u_ip\t$u_host\t$u_agent\t$imgext";
		//usercode 差し換え認識コード 描画開始 完了時間 レス先 を追加
		$userdata .= "\t$this->session_usercode\t$this->repcode\t$this->stime\t$time\t$this->resto\t$this->tool\t$this->hide_animation";
		$userdata .= "\n";
		
		// 情報データをファイルに書き込む
		file_put_contents(TEMP_DIR.$this->imgfile.".dat",$userdata,LOCK_EX);
			
		if(!is_file(TEMP_DIR.$this->imgfile.'.dat')){
			$this->error_msg($this->en ? "Your picture upload failed!\nPlease try again!" : "投稿に失敗。\n時間を置いて再度投稿してみてください。");
		}
		chmod(TEMP_DIR.$this->imgfile.'.dat',PERMISSION_FOR_LOG);

	}
					
	private function move_uploaded_image(): void {

		if(!isset ($_FILES["picture"]) || $_FILES['picture']['error'] != UPLOAD_ERR_OK) {
			$this->error_msg($this->en ? "Your picture upload failed!\nPlease try again!" : "投稿に失敗。\n時間を置いて再度投稿してみてください。");
		}
		
		if(SIZE_CHECK && ($_FILES['picture']['size'] > (PICTURE_MAX_KB * 1024))){
			$this->error_msg($this->en ? "The size of the picture is too big. " : "ファイルサイズが大きすぎます。");
		}

		if(mime_content_type($_FILES['picture']['tmp_name'])!=='image/png'){
			$this->error_msg($this->en ? "Your picture upload failed!\nPlease try again!" : "投稿に失敗。\n時間を置いて再度投稿してみてください。");
		}

		if(function_exists("ImageCreateFromPNG")){//PNG画像が壊れていたらエラー
			$im_in = @ImageCreateFromPNG($_FILES['picture']['tmp_name']);
			if(!$im_in){
				$this->error_msg($this->en ? "The image appears to be corrupted.\nPlease consider saving a screenshot to preserve your work." : "破損した画像が検出されました。\nスクリーンショットを撮り作品を保存する事を強くおすすめします。");
			}else{
				if(PHP_VERSION_ID < 80000) {//PHP8.0未満の時は
					ImageDestroy($im_in);
				}
			}
		}

		// [$w,$h]=getimagesize($_FILES['picture']['tmp_name']);

		// if($w && $this->pmax_w && $w > $this->pmax_w || $h && $this->pmax_h && $this->pmax_h > $this->pmax_h){//幅と高さ
		// 	//規定サイズ違反を検出しました。画像は保存されません。
		// 	$this->error_msg($this->en ? "The image dimensions are too large." : "画像のサイズが大きすぎます。");
		// }

		$success = move_uploaded_file($_FILES['picture']['tmp_name'], TEMP_DIR.$this->imgfile.'.png');
		
		if(!$success||!is_file(TEMP_DIR.$this->imgfile.'.png')) {
			$this->error_msg($this->en ? "Your picture upload failed!\nPlease try again!" : "投稿に失敗。\n時間を置いて再度投稿してみてください。");
		}
		chmod(TEMP_DIR.$this->imgfile.'.png',PERMISSION_FOR_DEST);
	}


/**
 * アップロードされた作業ファイルを一時ディレクトリに保存する
 * 失敗してもエラーは出さず、画像のみ投稿する
 * @param string $key $_FILESのキー
 * @param string|string[] $mimes 許可するMIMEタイプ
 * @param string $ext 保存時の拡張子
 */
	private function move_uploaded_project_file(string $key, $mimes, string $ext): void {
		if(isset($_FILES[$key]) && ($_FILES[$key]['error'] == UPLOAD_ERR_OK)){
			if(in_array(mime_content_type($_FILES[$key]['tmp_name']), (array)$mimes, true)){
				if(!SIZE_CHECK || ($_FILES[$key]['size'] < (PSD_MAX_KB * 1024))){
					//作業ファイルのアップロードができなかった場合はエラーメッセージはださず、画像のみ投稿する。 
					move_uploaded_file($_FILES[$key]['tmp_name'], TEMP_DIR.$this->imgfile.'.'.$ext);
					if(is_file(TEMP_DIR.$this->imgfile.'.'.$ext)){
						chmod(TEMP_DIR.$this->imgfile.'.'.$ext,PERMISSION_FOR_DEST);
					}
				}
			}
		}
	}

	private function error_msg(?string $message): void {
		switch ($this->error_type){
			case "neo":
				$errtext="error\n";
			break;
			case "chi":
				$errtext="CHIBIERROR ";
			break;
			case "klecks":
				$errtext="";
			break;
			default:
			$errtext="";
		}

		header('Content-type: text/plain');
		die(h($errtext.$message));
	}
}
