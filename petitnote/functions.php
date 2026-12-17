<?php
//Petit Note (c)さとぴあ @satopian 2021-2026 MIT License
//https://paintbbs.sakura.ne.jp/

$functions_ver=20261215;

//IPアドレス関連処理のインスタンスを作成
$checkip = new CheckIp();

/**
 * 編集モードログアウト
 */
function logout(): void {
	session_sta();
	unset($_SESSION['admindel']);
	unset($_SESSION['userdel']);

	branch_destination_of_location();
}
/**
 * 管理者モードログアウト 
 */
function logout_admin(): void {
	session_sta();
	unset($_SESSION['admindel']);
	unset($_SESSION['adminpost']);

	branch_destination_of_location();
}

/**
 * 合言葉認証 
 */
function aikotoba(): void {
	global $aikotoba,$en,$keep_aikotoba_login_status;

	check_same_origin();
	//投稿間隔をチェック
	check_submission_interval();
	//禁止ホストをチェック
	check_badhost();
	//Fetch API以外からのPOSTを拒否
	check_post_via_javascript();

	session_sta();
	if(!$aikotoba || !hash_equals($aikotoba,(string)filter_input_data('POST','aikotoba'))){
		if(isset($_SESSION['aikotoba'])){
			unset($_SESSION['aikotoba']);
		}
		if((string)filter_input_data('COOKIE','aikotoba')){
			setcookie('aikotoba', '', time() - 3600);//クッキーを削除
		} 
		error($en?'The secret word is wrong.':'合言葉が違います。');
	}
	if($keep_aikotoba_login_status){
		setcookie("aikotoba",$aikotoba, time()+(86400*30),"","",false,true);//1ヶ月
	}

	$_SESSION['aikotoba']='aikotoba';

	// 処理が終了したらJavaScriptでリロード

}

/**
 * 記事の表示に合言葉を必須にする
 * @param bool $required_flag 合言葉の入力が必要なページかどうか。
 * @return void
 */
function aikotoba_required_to_view(bool $required_flag=false): void {

	global $use_aikotoba,$aikotoba_required_to_view,$skindir,$en,$petit_lot,$boardname;

	//不正な値チェック
	$page=(int)filter_input_data('GET','page',FILTER_VALIDATE_INT);
	$resno=(int)filter_input_data('GET','resno',FILTER_VALIDATE_INT);
	if($page<0||$resno<0){//負の値の時はトップページにリダイレクト
		redirect("./");
	}
	//先に年齢確認を行う
	age_check_required_to_view();

	$required_flag=($use_aikotoba && $required_flag);

	if(!$aikotoba_required_to_view && !$required_flag){
	return;
	}

	$admin_pass= null;

	if(!aikotoba_valid()){
		set_form_display_time();
		$templete='aikotoba.html';
		include __DIR__.'/'.$skindir.$templete;
		exit();//return include では処理が止まらない。 
	}
}
/**
 * ページのコンテキストをセッションに保存 
 */
function set_page_context_to_session(){
	session_sta();
	// セッションに保存
	$_SESSION['current_page_context'] = [
		'page' => (int)filter_input_data('GET', 'page', FILTER_VALIDATE_INT),
		'resno' => filter_input_data('GET', 'resno', FILTER_VALIDATE_INT),//未設定時はnull。intでキャストしない事。
		'catalog' => (bool)(filter_input_data('GET', 'mode')==='catalog'),
		'res_catalog' => (bool)filter_input_data('GET', 'res_catalog', FILTER_VALIDATE_BOOLEAN),
		'misskey_note' => (bool)filter_input_data('GET', 'misskey_note', FILTER_VALIDATE_BOOLEAN),
		'search' => (bool)(filter_input_data('GET', 'mode')==='search'),
		'radio' => (int)filter_input_data('GET', 'radio', FILTER_VALIDATE_INT),
		'imgsearch' => (bool)filter_input_data('GET', 'imgsearch', FILTER_VALIDATE_BOOLEAN),
		'q' => (string)filter_input_data('GET', 'q'),
	];
	$_SESSION['current_resid'] = null;
}
/**
 * 年齢確認ボタン押下でCookieを発行
 */
function age_check(): void {

	check_same_origin();

	$agecheck_passed = (bool)filter_input_data('POST','agecheck_passed',FILTER_VALIDATE_BOOLEAN);
	if($agecheck_passed){
		setcookie("p_n_agecheck_passed","1", time()+(86400*30),"","",false,true);//1ヶ月
	}
	// 処理が終了したらJavaScriptでリロード
}
/**
 * 記事の表示に年齢確認を必須にする 
 */
function age_check_required_to_view(): void {
	global $underage_submit_url;
	global $age_check_required_to_view,$skindir,$en,$petit_lot,$boardname;
	$age_check_required_to_view = $age_check_required_to_view ?? false;
	$underage_submit_url = $underage_submit_url ?? 'https://www.google.com/';

	if(!$age_check_required_to_view){
		setcookie("p_n_agecheck_passed","0", time()+(86400*30),"","",false,true);//1ヶ月
	return;
	}

	$admin_pass= null;
	$agecheck_passed = (bool)filter_input_data('COOKIE','p_n_agecheck_passed');
	if(!$agecheck_passed){
		$templete='age_check.html';
		include __DIR__.'/'.$skindir.$templete;
		exit();//return include では処理が止まらない。 
	}
}

/**
 * 管理者パスワードを確認
 * @param string|null $pwd 入力されたパスワード
 * @return bool パスワードが正しいかどうか
 */
function is_adminpass(?string $pwd): bool {
	global $admin_pass,$second_pass,$reject_if_no_reverse_dns_admin_login;
	global $checkip;

	if($reject_if_no_reverse_dns_admin_login && $checkip->has_no_reverse_dns_ipv4()){//ホスト名がipアドレスになる場合は
		return false; //リバースDNSがない場合はfalse
	}
	$pwd=(string)$pwd;
	return ($pwd && $admin_pass && $second_pass && !hash_equals($admin_pass,$second_pass) && hash_equals($admin_pass,$pwd));
}

/**
 * 管理者ログイン
 * @return void
 */
function admin_in(): void {
	global $boardname,$use_diary,$petit_lot,$petit_ver,$skindir,$en,$latest_var;

	check_same_origin();
	//禁止ホストをチェック
	check_badhost(['admin_in'=>true]);
	aikotoba_required_to_view();
	//古いテンプレート用の使用しない変数
	$page = $resno = $catalog = $res_catalog = $search = $radio = $imgsearch = $q = $id = "";

	session_sta();

	$admindel=admindel_valid();
	$aikotoba=aikotoba_valid();
	$userdel=isset($_SESSION['userdel'])&&($_SESSION['userdel']==='userdel_mode');
	$adminpost=adminpost_valid();

	$page= $_SESSION['current_page_context']["page"] ?? 0;
	$resno= $_SESSION['current_page_context']["resno"] ?? 0;
	$resid = $_SESSION['current_resid'] ?? "";
	//フォームの表示時刻をセット
	set_form_display_time();
	$token = get_csrf_token();
	$csp_nonce = csp_nonce();
	$admin_pass= null;
	// HTML出力
	$templete='admin_in.html';
	include __DIR__.'/'.$skindir.$templete;
}
/**
 * 管理者投稿モード 
 */
function adminpost(): void {
	global $second_pass,$en;

	check_csrf_token();
	//禁止ホストをチェック
	check_badhost(['admin_in'=>true]);
	//投稿間隔をチェック
	check_submission_interval();
	//Fetch API以外からのPOSTを拒否
	check_post_via_javascript();
	//パスワードを5回連続して間違えた時は拒絶
	check_password_input_error_count();
	session_sta();
	if(!is_adminpass(filter_input_data('POST','adminpass'))){
		if(isset($_SESSION['adminpost'])){
			unset($_SESSION['adminpost']);
		} 
		error($en?'password is wrong.':'パスワードが違います。');
	}
	session_regenerate_id(true);

	$_SESSION['aikotoba']='aikotoba';
	$_SESSION['adminpost']=$second_pass;

	branch_destination_of_location();
}

/**
 * 管理者削除モード 
 */
function admin_del(): void {
	global $second_pass,$en;

	check_csrf_token();
	//禁止ホストをチェック
	check_badhost(['admin_in'=>true]);
	//投稿間隔をチェック
	check_submission_interval();
	//Fetch API以外からのPOSTを拒否
	check_post_via_javascript();
	//パスワードを5回連続して間違えた時は拒絶
	check_password_input_error_count();

	session_sta();
	if(!is_adminpass(filter_input_data('POST','adminpass'))){
		if(isset($_SESSION['admindel'])){
			unset($_SESSION['admindel']);
		} 
		error($en?'password is wrong.':'パスワードが違います。');
	}
	session_regenerate_id(true);

	$_SESSION['aikotoba']='aikotoba';
	$_SESSION['admindel']=$second_pass;

	branch_destination_of_location();
}
/**
 * ユーザー削除モード 
 */
function userdel_mode(): void {

	//禁止ホストをチェック
	check_badhost();
	session_sta();
	$_SESSION['userdel']='userdel_mode';

	branch_destination_of_location();
}

/**
 * 管理者投稿モードのsessionを確認 
 */
function adminpost_valid(): bool {
	global $second_pass;
	session_sta();
	return isset($_SESSION['adminpost']) && ($second_pass && hash_equals($second_pass,$_SESSION['adminpost']));
}
/**
 * 管理者削除モードのsessionを確認
 */
function admindel_valid(): bool {
	global $second_pass;
	session_sta();
	return isset($_SESSION['admindel']) && ($second_pass && hash_equals($second_pass,$_SESSION['admindel']));
}
/**
 * ユーザー削除モードのsessionを確認
 */
function userdel_valid(): bool {
	session_sta();
	return isset($_SESSION['userdel'])&& hash_equals($_SESSION['userdel'],'userdel_mode');
}
/**
 * 合言葉の確認 
 */
function aikotoba_valid(): bool {
	global $keep_aikotoba_login_status,$aikotoba,$use_aikotoba,$aikotoba_required_to_view;
	if(!$use_aikotoba && !$aikotoba_required_to_view){
		return true;//合言葉のチェックが必要ない時
	}
	session_sta();
	$keep=$keep_aikotoba_login_status ? ($aikotoba && hash_equals($aikotoba,(string)filter_input_data('COOKIE','aikotoba'))
	) : false;
	return ($keep||isset($_SESSION['aikotoba'])&& hash_equals($_SESSION['aikotoba'],'aikotoba'));
}

/**
 * センシティブコンテンツ 
 */
function view_nsfw(): void {

	$view=(bool)filter_input_data('POST','view_nsfw',FILTER_VALIDATE_BOOLEAN);
	if($view){
		setcookie("nsfwc",'on',time()+(60*60*24*30),"","",false,true);
	}

	branch_destination_of_location();
}

/**
 * 閲覧注意画像を隠す隠さない 
 */
function set_nsfw_show_hide(): void {

	check_same_origin();

	$view=(bool)filter_input_data('POST','set_nsfw_show_hide');
	if($view){
		setcookie("p_n_set_nsfw_show_hide","1",time()+(60*60*24*365),"","",false,true);
	}else{
		setcookie("p_n_set_nsfw_show_hide","0",time()+(60*60*24*365),"","",false,true);
	}
}

/**
 * ダークモード
 */
function set_darkmode(): void {

	check_same_origin();

	$darkmode=(bool)filter_input_data('POST','darkmode');
	if($darkmode){
		setcookie("p_n_set_darkmode","1",time()+(60*60*24*365),"","",false,true);
		header('Content-type: text/plain');
		echo "darkmode";
	}else{
		setcookie("p_n_set_darkmode","0",time()+(60*60*24*365),"","",false,true);
		header('Content-type: text/plain');
		echo "";
	}
}

/**
 * ログイン・ログアウト時のLocationを分岐 
 */
function branch_destination_of_location(): void {
	$paintcom=(bool)filter_input_data('POST','paintcom',FILTER_VALIDATE_BOOLEAN);
	if($paintcom){
		location_paintcom();
	}

	session_sta();
	// セッションの値を変数に展開（安全な方法）
	$page_contexts = $_SESSION['current_page_context'] ?? [];
	foreach ($page_contexts as $key => $value) {
		if (in_array($key, ['page', 'resno', 'catalog', 'res_catalog', 'misskey_note' , 'search', 'radio', 'imgsearch', 'q'])) {
			$$key = $value; // 変数の動的作成
		}
	}

	$page = $page ?? 0;
	$resno = $resno ?? 0;
	$catalog = $catalog ?? false;
	$res_catalog = $res_catalog ?? false;
	$misskey_note = $misskey_note ?? false;
	$search = $search ??	false;
	$radio = $radio ?? 0;
	$imgsearch = $imgsearch ?? false;
	$q = $q ?? '';

	if($resno){
		if(!is_file(LOG_DIR.$resno.'.log')){
			redirect('./');
		}
		$resid = $_SESSION['current_resid'] ?? "";//intの範囲外
		$resid = ctype_digit($resid) ? $resid : "";
		$res_param = $res_catalog ? '&res_catalog=on' : ($misskey_note ? '&misskey_note=on' : '');
		$res_param .= $resid ? "&resid={$resid}" : '';

		redirect('./?resno='.h($resno).$res_param);
	}
	if($catalog){
		redirect('./?mode=catalog&page='.h($page));
	}
	if($search){
		redirect('./?mode=search&page='.h($page).'&imgsearch='.h($imgsearch ? "on" : "off").'&q='.h($q).'&radio='.h($radio));
	}
	//ここまでに別処理がなければ通常ページ
	if($page<0){//負の値の時はトップページにリダイレクト
		redirect('./');
	}
	redirect('./?page='.h($page));
}
//非同期通信の時にpaintcom()を呼び出すためのリダイレクト
function location_paintcom(): void {
	redirect('./?mode=paintcom');
}
/**
 * リダイレクト
 * @param string|null $url リダイレクト先のURL。nullの場合はトップページにリダイレクト。
 */
function redirect(?string $url): void {
	header("Location: {$url}");
	exit();
}
/**
 * コンティニュー認証
 */
function check_cont_pass(): void {
	global $en;

	check_submission_interval();
	check_csrf_token();

	$adminmode = adminpost_valid() || admindel_valid(); 

	$no = (string)filter_input_data('POST', 'no',FILTER_VALIDATE_INT);
	$id = (string)filter_input_data('POST', 'time');//intの範囲外
	$pwd=t(filter_input_data('POST', 'pwd'));//パスワードを取得
	$pwd=$pwd ?: t(filter_input_data('COOKIE','pwdc'));//未入力ならCookieのパスワード
	$flag = false;
	if(!is_file(LOG_DIR."$no.log")){
		error($en? 'The article does not exist.':'記事がありません。');
	}
	check_open_no($no);
	$rp=openFile(LOG_DIR."$no.log","r");
	file_lock($rp,LOCK_SH);
	while ($line = fgets($rp)) {
		if(!trim($line)){
			continue;
		}
		if(strpos($line,"\t".$id."\t")!==false){
			[$_no,$sub,$name,$verified,$com,$url,$imgfile,$w,$h,$thumbnail,$painttime,$log_md5,$tool,$pchext,$time,$first_posted_time,$host,$userid,$hash,$oya]=explode("\t",trim($line));
			if($id===$time && $no===$_no && ($adminmode && $verified ==='adminpost' || pwd_verify($pwd,$hash))){
				$flag = true;
				break;
			}
			break;
		}
	}
	closeFile($rp);
	if(!$flag){
		error($en?'password is wrong.':'パスワードが違います。');
	}
}

/**
 * コンティニュー前画面のペイントツールを選択可能に 
 */
function set_app_select_enabled_session() : void {
	check_same_origin();
	session_sta();
	$_SESSION['enableappselect'] = true;
}

/**
 * @param string|null $tool ペイントツールの略称
 * @return string ペイントツールの略称。設定されていない略称の場合は'???'を返す。
 */
function is_paint_tool_name(?string $tool): string {
	return in_array($tool,['neo','chi','klecks','tegaki','axnos']) ? $tool : '???';
}

/**
 * ログ出力の前処理 行から情報を取り出す
 * @param array $line ログの1行をタブで分割した配列
 * @param array $options オプション
 * @return array 投稿情報の配列
 */
function create_res(array $line,array $options=[]): array {
	global $root_url,$boardname,$do_not_change_posts_time,$en,$mark_sensitive_image,$set_all_images_to_nsfw,$all_hide_painttime,$hide_userid;
	[$no,$sub,$name,$verified,$com,$url,$imgfile,$w,$h,$thumbnail,$paintsec,$log_hash_img,$abbr_toolname,$pchext,$time,$first_posted_time,$host,$userid,$hash,$oya]=$line;

	$time = basename($time);

	$isset_catalog = isset($options['catalog']);
	$isset_search = isset($options['search']);
	$is_badhost = $options['is_badhost'] ?? false;

	$is_oya = ($oya === "oya");

	$res=[];

	$continue = true;
	$upload_image = false;
	$tool=switch_tool($abbr_toolname);

	if($abbr_toolname==='upload'){
		$continue = false;
		$upload_image = true;
	}

	$anime = $pchext ? in_array($pchext,['.pch','.tgkr']) : false; 
	$hide_thumbnail = $mark_sensitive_image ? (strpos($thumbnail,'hide_')!==false) :'';
	$hide_thumbnail = $set_all_images_to_nsfw ?: $hide_thumbnail;

	$_w=(string)$w;
	$_h=(string)$h;
	if($hide_thumbnail){
		[$w,$h]=image_reduction_display($w,$h,300,300);
	}
	$w=(string)$w;
	$h=(string)$h;

	$thumbnail_webp = ((strpos($thumbnail,'thumbnail_webp')!==false)) ? $time.'s.webp' : false; 
	$thumbnail_jpg = (!$thumbnail_webp && strpos($thumbnail,'thumbnail')!==false) ? $time.'s.jpg' : false; 

	$thumbnail_img = $thumbnail_webp ?: $thumbnail_jpg;

	$link_thumbnail= ($thumbnail_img || $hide_thumbnail); 
	$painttime = !$isset_catalog ? calcPtime($paintsec) : false;

	$datetime = $do_not_change_posts_time ? microtime2time($first_posted_time) : microtime2time($time);
	$date=$datetime ? date('y/m/d',(int)$datetime):'';

	$check_elapsed_days = !$isset_catalog ? check_elapsed_days($time) : true;//念のためtrueに
	$verified = ($verified==='adminpost');
	$three_point_sub = ($isset_catalog && (mb_strlen($sub)>15)) ? '…' :'';
	$webpimg = $imgfile ? is_file('webp/'.$time.'t.webp') : false;
	$com = (!$isset_catalog || $isset_search) ? $com : '';
	$com = $com !=='' ? (!$isset_search ? str_replace('"\n"',"\n",$com) : str_replace('"\n"'," ",$com)) : '';
	$adminpost_valid = adminpost_valid();
	$admindel_valid = admindel_valid();
	$is_admin = $admindel_valid || $adminpost_valid;
	$res=[
		'no' => $no,
		'sub' => $sub,
		'substr_sub' => $isset_catalog ? mb_substr($sub,0,15).$three_point_sub : $sub,
		'name' => $name,
		'verified' => $verified,
		'com' => $com,
		'url' => validated_url($url),
		'img' => $imgfile,
		'thumbnail' => $thumbnail_img,//webp or jpegのサムネイルのファイル名
		'painttime' => ((!$all_hide_painttime || $is_admin) && $painttime) ? $painttime['ja'] : '',
		'painttime_en' => ((!$all_hide_painttime || $is_admin) && $painttime) ? $painttime['en'] : '',
		'paintsec' => !$all_hide_painttime ? $paintsec : '',
		'w' => ($w && ctype_digit($w)) ? $w :'',
		'h' => ($h && ctype_digit($h)) ? $h :'',
		'_w' => ($_w && ctype_digit($_w)) ? $_w :'',
		'_h' => ($_h && ctype_digit($_h)) ? $_h :'',
		'tool' => $tool,
		'abbr_toolname' => $abbr_toolname,
		'upload_image' => $upload_image,
		'pchext' => $pchext,
		'anime' => $anime,
		'continue' => ($check_elapsed_days && !$is_badhost) ? $continue : ($adminpost_valid ? $continue : false),
		'first_posted_time' => $first_posted_time,
		'time' => $time,
		'date' => $date,
		'datetime' => $datetime,
		'host' => $admindel_valid ? $host : '',
		'userid' => (!$hide_userid || $is_admin) ? $userid : '',
		'check_elapsed_days' => $check_elapsed_days,
		'encoded_name' => (!$isset_catalog || $isset_search) ? rawurlencode($name) : '',
		'encoded_no' => (!$isset_catalog && $is_oya) ? rawurlencode('['.$no.']') : '',
		'encoded_sub' => (!$isset_catalog && $is_oya) ? rawurlencode($sub) : '',
		'encoded_u' => (!$isset_catalog && $is_oya) ? rawurlencode($root_url.'?resno='.$no) : '',//tweet
		'encoded_item_u' => !$isset_catalog ? rawurlencode($root_url.'?resno='.$no.'&resid='.$first_posted_time) : '',//tweet
		'encoded_t' => !$isset_catalog ? rawurlencode('['.$no.']'.$sub.($name !== '' ? ' by '.$name : '').' - '.$boardname) : '',
		'oya' => $oya,
		'webpimg' => $webpimg ? 'webp/'.$time.'t.webp' :false,
		'hide_thumbnail' => $hide_thumbnail, //サムネイルにぼかしをかける時
		'link_thumbnail' => $link_thumbnail, //サムネイルにリンクがある時
		'not_deleted' => $oya ==='oya' ? !is_oya_row_blank([$name,$com,$url,$imgfile,$userid]) : true, //表示する記事がある親
	];

	foreach($res as $key=>$val){
		$res[$key]=h($val);
	}

	return $res;
}

/**
 * スレッドの親が削除すみかどうか判定する。
 * 配列の項目がすべて空ならtrueを返す。
 * @param array $values 判定する項目(name, com, url, imgfile, userid など)
 * @return bool
 */
function is_oya_row_blank(array $values): bool {
	foreach ($values as $value) {
		if (($value ?? '') !== '') {
			return false;
		}
	}
	return true;
}

/**
 * ペイントツールの略称を正式名称に変換する
 * @param string|null $tool ペイントツールの略称
 * @return string ペイントツールの正式名称
 */
function switch_tool(?string $tool): string {
	global $en;
	switch($tool){
		case 'neo':
			$tool='PaintBBS NEO';
			break;
		case 'PaintBBS':
			$tool='PaintBBS';
			break;
		case 'shi-Painter':
			$tool='Shi-Painter';
			break;
		case 'chi':
			$tool='litaChix';
			break;
		case 'klecks':
			$tool='Klecks';
			break;
		case 'tegaki':
			$tool='Tegaki';
			break;
		case 'axnos':
			$tool='Axnos Paint';
			break;
		case 'upload':
			$tool=$en?'Upload':'アップロード';
			break;
		default:
			$tool='';
			break;
	}
	return $tool;
}

/**
 * 重複チェックのための配列を全体ログを元に作成
 * @param array $chk_log_arr 全体ログの配列
 * @param string|null $resno 現在のレス番号。
 */
function create_chk_lins(array $chk_log_arr,?string $resno): array {

	$chk_resnos=[];
	foreach($chk_log_arr as $chk_log){
		[$chk_resno]=explode("\t",$chk_log,2);
		$chk_resnos[]=$chk_resno;
	}
	$chk_lines=[];
	//条件分岐で新規投稿に変更になった時のエラー回避
	foreach($chk_resnos as $chk_resno){
		//$resnoのログファイルは開かない
		if(($chk_resno!==$resno)&&is_file(LOG_DIR."{$chk_resno}.log")){

		check_open_no($chk_resno);
		$cp=openFile(LOG_DIR."{$chk_resno}.log","r");

		while($line=fgets($cp)){
			if(!trim($line)){
				continue;
			}
			$chk_lines[]=$line;
			}
			closeFile($cp);
		}
	}
	return $chk_lines;
}

/**
 * ファイル名が重複しない投稿時刻を作成 
 */
function create_post_time(): string {
	$time = (string)(time().substr(microtime(),2,6));	//投稿時刻
	//画像重複チェック
	$testexts=['.gif','.jpg','.png','.webp'];
	foreach($testexts as $testext){
		if(is_file(IMG_DIR.$time.$testext)){
			$time=(string)(substr($time,0,-6)+1).(string)substr($time,-6);
		break;	
		}
	}
	//一時ファイル重複チェック
	$time= is_file(TEMP_DIR.$time.'.tmp') ?	(string)(substr($time,0,-6)+1).(string)substr($time,-6) : $time;
	$time=basename($time);
	return $time;
}

/**
 * ログファイルを1行ずつ読み込んで配列に入れる
 * @param resource|false $fp
 * @return array
 */
function create_array_from_fp($fp): array {
	global $en;
	// ファイルポインタを先頭に移動
	rewind($fp);
	$arr=[];
	while ($lines = fgets($fp)) {
		if(!trim($lines)){
			continue;
		}
		$arr[]=$lines;
	}
	return $arr;
}

/**
 * ページング
 * 最初と最後のページ番号を取得
 * @param int $page 現在のページ番号
 * @param int $pagedef 1ページあたりの表示件数
 */
function calc_pagination_range(int $page,int $pagedef): array {

	$start_page=$page-$pagedef*8;
	$end_page=$page+($pagedef*8);
	if($page<$pagedef*17){
		$start_page=0;
		$end_page=$pagedef*17;
	}
	return [$start_page,$end_page];	
}	
/**
 * ページング
 * 前のページと次のページのページの番号を取得
 * @param int $page 現在のページ番号
 * @param int $pagedef 1ページあたりの表示件数
 * @param int $count_alllog 全体のログの件数
 * @return array 前のページと次のページのページの番号。次のページ
 */
function get_prev_next_pages(int $page,int $pagedef,int $count_alllog): array {
	$next=(($page+$pagedef)<$count_alllog) ? $page+$pagedef : false;//ページ番号がmaxを超える時はnextのリンクを出さない
	$prev=((int)$page<=0) ? false : ($page-$pagedef);//ページ番号が0の時はprevのリンクを出さない
	$prev=($prev<0) ? 0 : $prev;
	return [$prev,$next];
}

/**
 * ユーザーip 
 * @return string
 */
function get_uip(): string {
	global $checkip;
	return $checkip->ip;
}

/**
 * ユーザーhost 
 * @return string
 */
function get_uhost(): string {
	global $checkip;
	return $checkip->host;
}

/**
 * タブを除去
 * @param string|null $str 入力文字列
 * @return string タブを除去した文字列。入力がnullまたは空文字の場合は空文字を返す。
 */
function t(?string $str): string {
	if(zero_check($str)){
		return '0';
	}
	if(!$str){
		return '';
	}
	return (string)str_replace("\t","",(string)$str);
}
/**
 * タグを除去
 * @param string|null $str 入力文字列
 * @return string タグを除去した文字列。入力がnullまたは空文字の場合は空文字を返す。
 */
function s(?string $str): string {
	if(zero_check($str)){
		return '0';
	}
	if(!$str){
		return '';
	}
	return strip_tags((string)$str);
}
/**
 * HTMLエスケープ
 * @param string|null $str 入力文字列
 * @return string HTMLエスケープした文字列。入力がnullまたは空文字の場合は空文字を返す。
 */
function h(?string $str) :string{
	if(zero_check($str)){
		return '0';
	}
	if(!$str){
		return '';
	}
	return htmlspecialchars($str,ENT_QUOTES,"utf-8",false);
}

/**
 * 0 または "0" かどうか
 * @param int|string|null $str
 */
function zero_check($str): bool {
	return($str === 0 || $str === '0');
}
/**
 * コメント出力
 * @param string|null $str コメントの文字列。nullまたは空文字の場合は空文字を返す。
 * @param string|null $verified コメントが管理者投稿であるかどうか。
 * @return string コメントをHTML形式で出力した文字列。入力がnullまたは空文字の場合は空文字を返す。
 * 
 */
function com(?string $str,?string $verified=""): string {
	global $use_autolink;

	if($str === null || $str === ''){
		return '';
	}
	if($use_autolink){
	$str=md_link($str,$verified);
	$str=auto_link($str,$verified);
	}
	return nl2br($str,false);
}

/**
 * マークダウン記法のリンクをHTMLに変換
 * @param string|null $str コメントの文字列。nullまたは空文字の場合は空文字を返す。
 * @param string|null $verified コメントが管理者投稿であるかどうか。
 * @return string マークダウン記法のリンクをHTMLに変換した文字列。入力がnullまたは空文字の場合は空文字を返す。
 */		
function md_link(?string $str, ?string $verified = ""): string {
	$rel = $verified ==='adminpost' ? 'rel="noopener noreferrer"' : 'rel="nofollow noopener noreferrer"';

	// 正規表現パターンを使用してマークダウンリンクを検出
	$pattern = "{\[((?:[^\[\]\\\\]|\\\\.)+?)\]\((https?://[^\s\)]+)\)}";

	// 変換処理
	$str = preg_replace_callback($pattern, function($matches) use ($rel) {
			// エスケープされたバックスラッシュを特定の文字だけ解除
			$text = str_replace(['\\[', '\\]', '\\(', '\\)'], ['[', ']', '(', ')'], $matches[1]);
			$url = validated_url($matches[2]);
			// 変換されたHTMLリンクを返す
			if(!$url){
				 // URLが無効ならテキストだけ返す
				return $text;
			}
			// URLが有効ならHTMLリンクを返す
			return '<a href="'.$url.'" target="_blank" '.$rel.'>'.$text.'</a>';
	}, $str);

	return $str;
}

/**
 * 自動リンク
 * @param string|null $str コメントの文字列。nullまたは空文字の場合は空文字を返す。
 * @param string|null $verified コメントが管理者投稿であるかどうか。
 * @return string コメント内のURLを自動的にHTMLリンクに変換した文字列。入力がnullまたは空文字の場合は空文字を返す。
 */
function auto_link(?string $str,?string $verified = ""): string {
	if(strpos($str, '<a') === false){ // マークダウン記法がなかった時
		if($verified === 'adminpost'){
			$rel = 'rel="noopener noreferrer"';
		}else{
			$rel = 'rel="nofollow noopener noreferrer"';
		}
		$str= preg_replace("{(https?://[\w!\?/\+\-_~=;:\.,\*&@#\$%\(\)'\[\]]+)}",'<a href="$1" target="_blank" '.$rel.'>$1</a>',$str);
	}
		return (string)$str;
}

/**
 * http/httpsのURLとして正しければ元の値を返し、そうでなければ空白を返す
 *
 * @param string|null $url
 * @return string
 */
function validated_url(?string $url): string {
	if(!$url){
		return '';
	}
	if (!filter_var($url, FILTER_VALIDATE_URL)) {
		return '';
	}
	$scheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?? '');
	if (!in_array($scheme, ['http', 'https'], true)) {
		return '';
	}
	return $url;
}

/**
 * mime typeを取得して拡張子を返す
 * @param string|null $img_file 画像ファイルのパス。nullまたは空文字の場合は空文字を返す。
 * @return string 画像ファイルの拡張子。対応していないファイル形式の場合は空文字を返す。
 */
function get_image_type (?string $img_file): string {

	if(!$img_file || !is_file($img_file)){
		return '';
	}

	$img_type = mime_content_type($img_file);

	switch ($img_type) {
		case "image/gif" : return ".gif";
		case "image/jpeg" : return ".jpg";
		case "image/png" : return ".png";
		case "image/webp" : return ".webp";
		default : return '';
	}
}
/**
 * ファイルがあれば削除
 * @param string|null $path ファイルのパス。nullまたは空文字の場合は何もしない。
 */
function safe_unlink (?string $path): void {
	clearstatcache();
	if ($path && is_file($path)) {
		unlink($path);
	}
}
/**
 * 一連の画像ファイルを削除（元画像、サムネ、動画）
 * @param string|null $imgfile 元画像のファイル名。nullまたは空文字の場合は元画像の削除をスキップする。
 * @param string|null $time 画像の投稿時刻。nullまたは空文字の場合はサムネイルと動画の削除をスキップする。
 */
function delete_files (?string $imgfile, ?string $time): void {

	$imgfile=basename($imgfile);
	$time=basename($time);
	safe_unlink(IMG_DIR.$imgfile);
	safe_unlink(THUMB_DIR.$time.'s.jpg');
	safe_unlink(THUMB_DIR.$time.'s.webp');
	safe_unlink('webp/'.$time.'t.webp');
	safe_unlink(IMG_DIR.$time.'.pch');
	safe_unlink(IMG_DIR.$time.'.spch');
	safe_unlink(IMG_DIR.$time.'.chi');
	safe_unlink(IMG_DIR.$time.'.aco');
	safe_unlink(IMG_DIR.$time.'.psd');
	safe_unlink(IMG_DIR.$time.'.tgkr');
	delete_res_cache();
}
/**
 * 1ページ目の配列を保存しているJSON形式のキャッシュファイルを削除
 */
function delete_res_cache (): void {
	safe_unlink(__DIR__.'/template/cache/index_cache.json');
}

/**
 * PNG形式またはWebP形式で上書き保存
 * @param bool $is_upload_img 画像がアップロードされたものかどうか
 * @param string|null $upload_img_mime_type アップロードされた画像のmime type
 * @param string|null $fname 画像のファイル名。nullまたは空文字の場合は何もしない。
 * @param string|null $time 画像の投稿時刻。nullまたは空文字の場合は何もしない。
 */
function convert2(bool $is_upload_img,?string $upload_img_mime_type,?string $fname,?string $time): void {
	global $max_kb,$max_file_size_in_png_format_paint,$max_file_size_in_png_format_upload;
	$upfile=TEMP_DIR.basename($fname);

	if(mime_content_type($upfile)==="image/gif"){
		return;//GIF形式の時は処理しない
	}

	clearstatcache();
	$filesize=filesize($upfile);

	//GDのPNGのサイズは少し大きくなるので制限値を1.5で割る
	$max_kb_size_over = ($filesize > ($max_kb * 1024 / 1.5));

	//お絵かき画像は必ずPNG形式
	//ファイルサイズが小さな時はもとのPNGのまま何もしない
	if(!$is_upload_img && $filesize < ($max_file_size_in_png_format_paint * 1024)){
			return;
	}

	switch($upload_img_mime_type){
		case "image/png":
			//サイズ違反チェック
			if($filesize < ($max_file_size_in_png_format_upload * 1024) && !$max_kb_size_over){
				$img = thumbnail_gd::thumb(TEMP_DIR,$fname,$time,null,null,['2png'=>true]);
			}else{
				//WebP形式で保存
				$img = thumbnail_gd::thumb(TEMP_DIR,$fname,$time,null,null,['2webp'=>true]);
			}
				break;
		case "image/jpeg":
				$img = thumbnail_gd::thumb(TEMP_DIR,$fname,$time,null,null,['2jpeg'=>true]);
				break;
		default:
			//上記caseに該当しないmime_typeの時、またはお絵かき画像の時は
			//WebP形式で保存
			$img = thumbnail_gd::thumb(TEMP_DIR,$fname,$time,null,null,['2webp'=>true]);
			break;
	}

	if(is_file($img)){
		rename($img,$upfile);//上書き保存
		chmod($upfile,0606);
	}
}

/**
 * Exifをチェックして画像が回転している時は上書き保存
 * @param string|null $upfile 画像ファイルのパス。nullまたは空文字の場合は何もしない。
 */
function check_jpeg_exif(?string $upfile): void {
	global $max_px;

	if((exif_imagetype($upfile) !== IMAGETYPE_JPEG ) || !function_exists("imagecreatefromjpeg")){
		return;
	}

	//画像回転の検出
	$exif = @exif_read_data($upfile);// サポートされていないタグの時に`E_NOTICE`が発生するので`@`をつける
	$orientation = $exif["Orientation"] ?? 1;

	if ($orientation === 1) {
		//画像が回転していない
		return;
	}

	[$w,$h] = getimagesize($upfile);

	$im_in = imagecreatefromjpeg($upfile);
	if(!$im_in){
		return;
	}
	switch ($orientation) {
		case 3:
			$im_in = imagerotate($im_in, 180, 0);
			break;
		case 6:
			$im_in = imagerotate($im_in, -90, 0);
			break;
		case 8:
			$im_in = imagerotate($im_in, 90, 0);
			break;
		default:
			break;
	}
	if(!$im_in){
		return;
	}
	if ($orientation === 6 || $orientation === 8) {
		// 90度または270度回転の場合、幅と高さを入れ替える
		[$w, $h] = [$h, $w];
	}
	$w_ratio = $max_px / $w;
	$h_ratio = $max_px / $h;
	$ratio = min($w_ratio, $h_ratio);
	$out_w = ceil($w * $ratio);//端数の切り上げ
	$out_h = ceil($h * $ratio);
	$im_out = $im_in;//縮小しない時
	//JPEG形式で何度も保存しなおすのを回避するため、
	//指定範囲内にリサイズしておく。
	if(function_exists("ImageCreateTrueColor") && function_exists("ImageCopyResampled")){
		$im_out = ImageCreateTrueColor($out_w, $out_h);
		ImageCopyResampled($im_out, $im_in, 0, 0, 0, 0, $out_w, $out_h, $w, $h);
	}
	// 画像を保存
	imagepng($im_out, $upfile, 3);//圧縮率3で保存
	// 画像のメモリを解放
	if(PHP_VERSION_ID < 80000) {//PHP8.0未満の時は
		imagedestroy($im_in);
		imagedestroy($im_out);
	}
}

/**
 * サムネイル作成
 * @param string|null $imgfile 元画像のファイル名。nullまたは空文字の場合はサムネイルの作成をスキップする。
 * @param string|null $time 画像の投稿時刻。nullまたは空文字の場合はサムネイルの作成をスキップする。
 * @param int $max_w サムネイルの最大幅
 * @param int $max_h サムネイルの最大高さ
 * @return string 作成されたサムネイルの種類。webpのサムネイルが作成された場合は'thumbnail_webp'、jpegのサムネ
 */
function make_thumbnail(?string $imgfile,?string $time,int $max_w,int $max_h): string {
	global $use_thumb; 
	$thumbnail='';
	if($use_thumb){//スレッドの画像のサムネイルを使う時
		if(thumbnail_gd::thumb(IMG_DIR,$imgfile,$time,$max_w,$max_h,['thumbnail_webp'=>true])){
			$thumbnail='thumbnail_webp';
		}
		//webpのサムネイルが作成できなかった時はjpegのサムネイルを作る
		if(!$thumbnail && thumbnail_gd::thumb(IMG_DIR,$imgfile,$time,$max_w,$max_h)){
			$thumbnail='thumbnail';
		}
	}
	//カタログ用webpサムネイル 
	thumbnail_gd::thumb(IMG_DIR,$imgfile,$time,300,800,['webp'=>true]);

	return $thumbnail;
}

/**
 * アップロード画像のファイルサイズが大きすぎる時は削除
 * @param resource|false $fp
 * @param resource|false $rp
*/
function delete_file_if_sizeexceeds(string $upfile,$fp,$rp): void {
	global $max_kb,$en;
	clearstatcache();
	$server_max_mb = get_upload_max_filesize();
	$max_b = $server_max_mb > 0
	? min($max_kb * 1024, $server_max_mb * 1024 * 1024)
	: $max_kb * 1024;
	if(filesize($upfile) > $max_b){
		closeFile($fp);
		closeFile($rp);
		safe_unlink($upfile);
		error($en? "Upload failed.\nFile size exceeds {$max_kb}kb.":"アップロードに失敗しました。\nファイル容量が{$max_kb}kbを超えています。");
	}
}

/**
 * エラー処理 
 * @param string $str エラーメッセージ
 * @param bool $historyback ヒストリーバックの有無
 */
function error(string $str,bool $historyback=true): void {

	global $boardname,$skindir,$en,$petit_lot;

	$petit_lot = $petit_lot ?? time();

	$asyncflag = (bool)filter_input_data('POST','asyncflag',FILTER_VALIDATE_BOOLEAN);
	$http_x_requested_with= (bool)(isset($_SERVER['HTTP_X_REQUESTED_WITH']));
	if($http_x_requested_with||$asyncflag){
		header('Content-type: text/plain');
		die(h("error\n{$str}"));
	}

	$admin_pass= null;
	$templete='error.html';
	include __DIR__.'/'.$skindir.$templete;
	exit();
}
/**
 * CSRFトークンを作成
 * @return string
 */
function get_csrf_token(): string {
	session_sta();
	$token=hash('sha256', session_id(), false);
	$_SESSION['token']=$token;

	return $token;
}
/**
 * CSRFトークンをチェック
 * @return void
*/
function check_csrf_token(): void {
	global $en;

	check_same_origin();
	session_sta();
	$token=(string)filter_input_data('POST','token');
	$session_token=isset($_SESSION['token']) ? (string)$_SESSION['token'] : '';

	if(!$token||!$session_token||!hash_equals($session_token,$token)){//タイミング攻撃対策としてhash_equals()を使用
		error($en?"CSRF token mismatch.\nPlease reload.":"CSRFトークンが一致しません。\nリロードしてください。");
	}
}
/**
 * nonceを作成
 * @return string
 */
function get_nonce(): string {
	$csp_nonce=bin2hex(random_bytes(16));
	return h($csp_nonce);
}

/**
 * CSP(Content-Security-Policy)ヘッダを出力し、インラインスクリプト用のnonceを返す
 *
 * $use_csp_nonce が false の時は何も出力せず、空文字を返す。
 * nonceは1回のアクセスにつき1回だけ作り、以降は同じ値を返す。
 * $csp_allow_hosts に書いた外部ホストは、script-src に追加で許可する。
 *
 * @return string nonce。CSPを使わない時は空文字
 */
function csp_nonce(): string {
	global $use_csp_nonce, $csp_allow_hosts;

	// 設定でオフなら、ヘッダを出さずに終わる
	if (!($use_csp_nonce ?? false)) {
		return '';
	}

	// nonceは最初の1回だけ作って、以降は同じ値を使い回す
	static $csp_nonce = null;
	if ($csp_nonce === null) {
		$csp_nonce = get_nonce();
	}

	// 許可リスト部分(形式が正しいものだけ)
	// ドメイン名末尾の`/`は自動的に除去される
	$allow_sources_array = [];
	foreach ($csp_allow_hosts ?? [] as $host) {
		$host = rtrim(trim((string)$host),'/');
		if (is_valid_csp_host($host)) {
			$allow_sources_array[] = $host;
		}
	}
	$allow = !empty($allow_sources_array) ? ' ' . implode(' ', $allow_sources_array) : '';
	header("Content-Security-Policy: script-src 'self' 'nonce-{$csp_nonce}'{$allow}; base-uri 'none'; object-src 'none'", false);

	return $csp_nonce;
}

/**
 * 許可リストの1件が、正しいホスト形式かを判定する
 *
 * 正しい例: https://www.googletagmanager.com
 *           https://*.google-analytics.com
 * 正しくない例: https以外、空白・;・,・改行を含むもの
 *
 * @param string $host
 * @return bool
 */
function is_valid_csp_host(string $host): bool {
	return preg_match('#^https://(\*\.)?[a-z0-9.-]+(:\d+)?\z#i', $host) === 1;
}


/**
 * session開始
 * ssession_start()のラッパー関数
 * @return void
 */
function session_sta(): void {
	global $session_name;

	$session_name = $session_name ?? 'session_petit';
	$httpsonly = (bool)($_SERVER['HTTPS'] ?? '');

	if(!isset($_SESSION)){
		ini_set('session.use_strict_mode', 1);
		session_set_cookie_params(
			0,"","",$httpsonly,true
		);
		session_name($session_name);
		session_start();
		header('Expires:');
		header('Cache-Control:');
		header('Pragma:');
	}
}

/**
 * 同一オリジンチェック
 */
function check_same_origin(): void {
	global $en,$usercode;

	if($_SERVER["REQUEST_METHOD"] != "POST"){
		header("HTTP/1.1 403 Forbidden");
		exit();
	}

	session_sta();
	$c_usercode = t(filter_input_data('COOKIE', 'usercode'));//user-codeを取得
	$session_usercode = isset($_SESSION['usercode']) ? t($_SESSION['usercode']) : "";
	if(!$c_usercode){
		error($en?'Cookie check failed.':'Cookieが確認できません。');
	}
	if(!$usercode || ($usercode!==$c_usercode)&&($usercode!==$session_usercode)){
		error($en?"User code mismatch.":"ユーザーコードが一致しません。");
	}

	$sec_fetch_site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
	$same_origin = ($sec_fetch_site === 'same-origin');
	
	if(!isset($_SERVER['HTTP_ORIGIN']) || !isset($_SERVER['HTTP_HOST'])){
		error($en?'Your browser is not supported. ':'お使いのブラウザはサポートされていません。');
	}
	if(!$same_origin && (parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST) !== $_SERVER['HTTP_HOST'])){
		error($en?"The post has been rejected.":'拒絶されました。');
	}
}

/**
 * 禁止ホストなら拒絶 
 * @param array $options
 */
function check_badhost(array $options=[]): void {
	global $en;

	if(is_badhost($options)){
		//禁止ホストの管理者ログインを解除
		unset($_SESSION['adminpost']);
		unset($_SESSION['admindel']);
		//編集･削除モードを解除
		unset($_SESSION['userdel']);
		error($en? 'Rejected.' : '拒絶されました。');
	}
}

/**
 * 記事の番号かどうかチェック
 * @param string|null $no 記事の番号。nullまたは空文字の場合はエラーになる。
 * @throws Exception エラーが発生した場合にスローされる例外
 */
function check_open_no(?string $no): void {
	global $en;
	$no=(string)$no;
	if(!ctype_digit($no)||$no !== basename($no)){
		error($en?'This operation has failed.':'失敗しました。');
	}
}

/**
 * ユーザーIDを取得
 * @param string|null $userip ユーザーのIPアドレス。nullまたは空文字の場合はIPアドレスを使用せずにユーザーIDを生成する。
 * @return string ユーザーID。セッションにユーザーIDが保存されている場合はその値を返し、そうでない場合はIPアドレスを元に生成したユーザーIDを返す。
 */
function getId (?string $userip): string {

	session_sta();
	return 
	(isset($_SESSION['userid'])&&$_SESSION['userid']) ?
	t($_SESSION['userid']) :
	t(substr(hash('sha256', $userip, false),-8));

}

/**
 * Asyncリクエストの時は処理を中断
 * @param string|null $upfile アップロードされたファイルのパス。nullまたは空文字の場合はファイルの削除をスキップする。
 */
function check_AsyncRequest(?string $upfile=''): void {
	//ヘッダーが確認できなかった時の保険
	$asyncflag = (bool)filter_input_data('POST','asyncflag',FILTER_VALIDATE_BOOLEAN);
	$paint_picrep = (bool)filter_input_data('POST','paint_picrep',FILTER_VALIDATE_BOOLEAN);
	$http_x_requested_with= (bool)(isset($_SERVER['HTTP_X_REQUESTED_WITH']));
	//Paintの画像差し換えの時はAsyncリクエストを継続
	if(!$paint_picrep && ($http_x_requested_with || $asyncflag)){//非同期通信ならエラーチェックだけすませて処理中断。通常フォームでやりなおし。
		safe_unlink($upfile);
		exit();
	}
}

/**
 * POSTがJavaScript経由かチェック 
 */
function check_post_via_javascript(): void {
	global $en;
	//JavaScriptが無効な時はエラー
		if(!isset($_SERVER['HTTP_X_REQUESTED_WITH'])){//asyncリクエストでなければ
		error($en?'Please enable JavaScript.':'JavaScriptを有効にしてください。');
	}
}

/**
 * フォームの表示時刻をセット 
 */
function set_form_display_time(): void {
	session_sta();
	$_SESSION['form_display_time'] = microtime(true);
}
/**
 * 投稿間隔をチェック 
 */
function check_submission_interval(): void {
	global $en;

	// 0.8秒の間隔を設ける
	$min_interval = 0.8;//0.8秒待機

	session_sta();
	if (!isset($_SESSION['form_display_time'])) {
		set_form_display_time();
		if (!isset($_SESSION['form_display_time'])){
			error($en?"The post has been rejected.":'拒絶されました。');
		}
	}
	$form_display_time = $_SESSION['form_display_time'];

	$now = microtime(true);

	$admin = (admindel_valid() || adminpost_valid());
	if($admin){
		return;
	}
	if (($now - $form_display_time) < $min_interval) {
		set_form_display_time();
		error($en? 'Please wait a little.':'少し待ってください。');
	}
}
/**
 * テンポラリ内のゴミ除去
 */
function deltemp(): void {
	global $check_password_input_error_count;
	$handle = opendir(TEMP_DIR);
	while ($file = readdir($handle)) {
		if(!is_dir(TEMP_DIR.$file) && is_file(TEMP_DIR.$file)){
			$file=basename($file);
			//pchアップロードペイントファイル削除
			//仮差し換えアップロードファイル削除
			$lapse = time() - filemtime(TEMP_DIR.$file);
			if(strpos($file,'pchup-')===0){
				if($lapse > (300)){//5分
					safe_unlink(TEMP_DIR.$file);
				}
			}else{
				if($lapse > (3*24*3600)){//3日
					safe_unlink(TEMP_DIR.$file);
				}
			}
		}
	}
	closedir($handle);
	$_file=__DIR__.'/template/errorlog/error.log';
	if(!$check_password_input_error_count){
		safe_unlink($_file);
	}
	if(is_file($_file)){
		$lapse = time() - filemtime($_file);
		if($lapse > (3*24*3600)){//3日
			safe_unlink($_file);
		}
	}
}

/**
 * NGワードがあれば拒絶
 */
function Reject_if_NGword_exists_in_the_post(): void {
	global $use_japanesefilter,$badstring,$badname,$badurl,$badstr_A,$badstr_B,$allow_comments_url,$max_com,$en;

	//禁止ホストをチェック
	check_badhost();

	$admin =(adminpost_valid()||admindel_valid());

	$name = t(filter_input_data('POST','name'));
	$sub = t(filter_input_data('POST','sub'));
	$url = t(filter_input_data('POST','url'));
	$com = t(filter_input_data('POST','com'));
	$pwd = t(filter_input_data('POST','pwd'));

	if($admin || is_adminpass($pwd)){
		return;
	}

	$com_len=strlen((string)$com);
	$name_len=strlen((string)$name);
	$sub_len=strlen((string)$sub);
	$url_len=strlen((string)$url);
	$pwd_len=strlen((string)$pwd);

	if($name_len > 30) error($en?'Name is too long':'名前が長すぎます。');
	if($sub_len > 80) error($en? 'Subject is too long.':'題名が長すぎます。');
	if($url_len > 100) error($en? 'URL is too long.':'URLが長すぎます。');
	if($com_len > $max_com) error($en? 'Comment is too long.':'本文が長すぎます。');
	if($pwd_len > 100) error($en? 'Password is too long.':'パスワードが長すぎます。');

	//UTF-8として扱えない値の時は 403 を返し拒絶する
	validateTextEncoding([$com,$name,$sub,$url,$pwd]);
	//チェックする項目から改行・スペース・タブを消す
	$chk_name = $name_len ? preg_replace("/\s/u", "", $name ) : '';
	$chk_sub = $sub_len ? preg_replace("/\s/u", "", $sub ) : '';
	$chk_url = $url_len ? preg_replace("/\s/u", "", $url ) : '';
	$chk_com  = $com_len ? preg_replace("/\s/u", "", $com ) : '';

	//本文に日本語がなければ拒絶
	if ($use_japanesefilter) {
		if ($com_len && !preg_match("/[ぁ-んァ-ヶｧ-ﾝー一-龠]+/u",$chk_com)) error($en?'Comment should have at least some Japanese characters.':'日本語で何か書いてください。');
	}

	//本文へのURLの書き込みを禁止
	if(!$allow_comments_url){
		if($com_len && preg_match('/:\/\/|\.co|\.ly|\.gl|\.net|\.org|\.cc|\.ru|\.su|\.ua|\.gd/i', $com)) error($en?'This URL can not be used in text.':'URLの記入はできません。');
	}

	// 使えない文字チェック
	if (is_ngword($badstring, [$chk_name,$chk_sub,$chk_url,$chk_com])) {
		error($en?'There is an inappropriate string.':'不適切な表現があります。');
	}
	// 使えない名前チェック
	if (is_ngword($badname, $chk_name)) {
		error($en?'This name cannot be used.':'この名前は使えません。');
	}
	// 使えないurlチェック
	if (is_ngword($badurl, $chk_url)) {
		error($en?'There is an inappropriate URL.':'不適切なURLがあります。');
	}

	//指定文字列が2つあると拒絶
	$bstr_A_find = is_ngword($badstr_A, [$chk_com, $chk_sub, $chk_name]);
	$bstr_B_find = is_ngword($badstr_B, [$chk_com, $chk_sub, $chk_name]);
	if($bstr_A_find && $bstr_B_find){
		error($en?'There is an inappropriate string.':'不適切な表現があります。');
	}
}
/**
 * NGワードチェック
 * @param array $ngwords
 * @param string|array $strs
 * @return bool
 */
function is_ngword ($ngwords, $strs): bool {
	if (empty($ngwords)||empty($strs) && !zero_check($strs)) {
		return false;
	}
	$strs = (array)$strs;//配列に変換
	foreach($ngwords as $i => $ngword){//拒絶する文字列
		$ngwords[$i]  = str_replace([" ", "　"], "", $ngword);
		$ngwords[$i]  = str_replace("/", "&#47;", $ngwords[$i]);
	}
	foreach ($strs as $str) {
		$str =str_replace("/", "&#47;", $str);
		foreach($ngwords as $ngword){//拒絶する文字列
			if ($ngword !=="" && preg_match("/{$ngword}/ui", $str)){
				return true;
			}
		}
		if (preg_match('/\p{M}{3,}/u', $str)) {
			return true;
		}
	}
	return false;
}

/**
 * 禁止ホストチェック
 * @param array $options
 */
function is_badhost(array $options=[]): bool {
	global $badhost,$reject_if_no_reverse_dns,$reject_if_no_reverse_dns_admin_login,$use_badhost_session_cache;
	global $checkip;

	//ホスト名が逆引きできないIPアドレスからの投稿を拒絶する
	$reject_dns = $reject_if_no_reverse_dns ?? false;
 //ホスト名が逆引きできないIPアドレスからの管理画面ログインを拒否する
	$reject_dns = (isset($options['admin_in']) && $reject_if_no_reverse_dns_admin_login || $reject_dns);
	//禁止ホストからのアクセスがあった時は、SESSIONにキャッシュする
	$use_badhost_session_cache = $use_badhost_session_cache ?? false;
	
	session_sta();

	$session_is_badhost = $_SESSION['is_badhost'] ?? false; //SESSIONに保存された値を取得
	if(!isset($options['admin_in']) && $use_badhost_session_cache && $session_is_badhost){
	//投稿時に禁止ホストフラグがSESSIONに保存されていたら拒絶する。管理者ログインは除外。
		return true;
	}
	//ホスト取得
	$userip = get_uip();
	$host = get_uhost();

	if($host === $userip){//ホスト名がipアドレスになる場合は
		if($reject_dns && $checkip->has_no_reverse_dns_ipv4()){
				// ホスト名逆引き不可の場合は、拒絶するのみで禁止ホストとしてsessionにキャッシュしない
				return true; //リバースDNSがない場合は拒絶
		}
		foreach($badhost as $value){
			if (preg_match("/\A$value/i",$host)) {//前方一致
			//管理者ログイン時はsessionにキャッシュしない
			if(!isset($options['admin_in'])){
				$_SESSION['is_badhost'] = true;
			}
				return true;
			}
		}
		return false;
	}else{
		foreach($badhost as $value){
			if (preg_match("/$value\z/i",$host)) {
			//管理者ログイン時はsessionにキャッシュしない
			if(!isset($options['admin_in'])){
				$_SESSION['is_badhost'] = true;
			}
				return true;
			}
		}
		return false;
	}
}

/**
 * 初期化 
 */
function init(): void {

	check_dir(__DIR__."/src");
	check_dir(__DIR__."/temp");
	check_dir(__DIR__."/thumbnail");
	check_dir(__DIR__."/log",0700);
	check_dir(__DIR__."/webp");
	check_dir(__DIR__."/template/cache");
	check_dir(__DIR__."/template/errorlog",0700);
	check_dir(__DIR__."/claplog",0700);
	if(!is_file(LOG_DIR.'alllog.log')){
	file_put_contents(LOG_DIR.'alllog.log','',FILE_APPEND|LOCK_EX);
	chmod(LOG_DIR.'alllog.log',0600);	
	}
}

/**
 * ディレクトリ作成
 * @param string $path ディレクトリのパス。
 * @param int $permission ディレクトリのパーミッション 未指定時は0707
 */
function check_dir (string $path,int $permission=0): void {

	if((is_dir($path)) && $permission){
		// 現在のパーミッションを取得（8進数下位3桁を抽出）
		$current_perms = fileperms($path) & 0777; 
		// 異なる場合のみ chmod を実行する
		if ($current_perms !== $permission) {
				chmod($path, $permission);
		}
	}

	$msg=initial_error_message();
	$permission = $permission ?: 0707;
	if (!is_dir($path)) {
		mkdir($path, $permission);
		chmod($path, $permission);
	}
	if (!is_readable($path) || !is_writable($path)){
		chmod($path, $permission);
	}
	if (!is_dir($path)){
		die(h($path) . $msg['001']);
	}
	if (!is_readable($path)){
		die(h($path) . $msg['002']);
	} 
	if (!is_writable($path)){
		die(h($path) . $msg['003']);
	} 
}

/**
 * ファイルの存在とアクセス権をチェック	
 * @param string $path ファイルのパス。
 * @param int $permission
 */
function check_file (string $path, int $permission=0): void {
	$msg=initial_error_message();

	if (!is_file($path)){
		die(h($path) . $msg['001']);
	} 

	if($permission){
		// 現在のパーミッションを取得（8進数下位3桁を抽出）
		$current_perms = fileperms($path) & 0777; 
		// 異なる場合のみ chmod を実行する
		if ($current_perms !== $permission) {
				chmod($path, $permission);
		}
	}

	if (!is_readable($path)){
		die(h($path) . $msg['002']);
	} 
}

/**
 * 初期化時に発生したエラーのエラーメッセージ
 */
function initial_error_message(): array {
	global $en;
	$msg['001']=$en ? ' does not exist.':'がありません。'; 
	$msg['002']=$en ? ' is not readable.':'を読めません。'; 
	$msg['003']=$en ? ' is not writable.':'を書けません。'; 
return $msg;	
}

/**
 * 一括書き込み（上書き）
 * @param resource|false $fp
 * @param string|null $data
 * @param array $options
 * @return void
 */
function writeFile ($fp,?string $data,array $options=[]): void {
	global $en;
	$no_error_msg = isset($options['no_error_msg']);
	$paintcom = isset($options['paintcom']);
	$allow_empty_write = isset($options["allow_empty"]);
	if(!$fp || (!$data && !$allow_empty_write)){
		if($paintcom){
			closeFile($fp);	
			location_paintcom();//未投稿画像の投稿フォームへ
		}
		if(!$no_error_msg){
			closeFile($fp);	
			error($en?'This operation has failed.':'失敗しました。');
		}
		return;
	}
	ftruncate($fp,0);
	rewind($fp);
	stream_set_write_buffer($fp, 0);
	fwrite($fp, $data);
}

/** 
 * ファイルポインタを開く
 * @param string $filename ファイル名
 * @param string $mode fopen()のモード
 * @param array $options オプション
 * @return resource
 */
function openFile($filename,$mode,array $options=[]){
	global $en;
	$fp = fopen($filename, $mode);
	if(!$fp){
		if(isset($options['paintcom'])){
			location_paintcom();//未投稿画像の投稿フォームへ
		}
		error($en?'This operation has failed.':'失敗しました。');
	}
	return $fp;
}

/**
 *flockのラッパー関数
 *LOCK_EXの時にのみエラー処理を行う 
 * @param resource|false $fp
 * @param int $lock
 * @param array $options
 * @return void
 */
function file_lock($fp, int $lock, array $options=[]): void {
	global $en;

	$paintcom = isset($options['paintcom']);
	if(!$fp){
		if($paintcom){
			location_paintcom();//未投稿画像の投稿フォームへ
		}
		if($lock === LOCK_EX){
			error($en?'This operation has failed.':'失敗しました。');
		}
		exit();
	}

	$flock=flock($fp, $lock);
	if (!$flock) {
		if($lock === LOCK_EX){//解除と共有ロックの時にはエラーメッセージを出さない
			closeFile($fp);	
			if($paintcom){
				location_paintcom();//未投稿画像の投稿フォームへ
			}
			error($en?'This operation has failed.':'失敗しました。');
		}
	}
}

/**
 * ファイルポインタを閉じる
 * @param resource|false $fp
 * @return void
 */
function closeFile ($fp): void {
	if($fp){
		fflush($fp);
		file_lock($fp, LOCK_UN);
		fclose($fp);
	}
}

/**
 * password_verify()のラッパー関数
 * パスワードが入力されていない時はfalseを返す
 * @param string|null $pwd
 * @param string|null $hash
 * @return bool
 */
function pwd_verify(?string $pwd,?string $hash):bool{
	if(!$pwd||!$hash){
		return false;
	}
	return password_verify($pwd,$hash);
}

/**
 *縮小表示 
 * @param int|string|null $w
 * @param int|string|null $h
 * @param int|string|null $max_w
 * @param int|string|null $max_h
 * @return array
 */
function image_reduction_display($w,$h,$max_w,$max_h): array {
	if(!ctype_digit((string)$w)||!ctype_digit((string)$h)){
		return ['',''];
	}

	if ($w > $max_w || $h > $max_h) {
		$w_ratio = $max_w / $w;
		$h_ratio = $max_h / $h;
		$ratio = min($w_ratio, $h_ratio);
		$w = ceil($w * $ratio);//端数の切り上げ
		$h = ceil($h * $ratio);
	}
	$reduced_size = [$w,$h];
	return $reduced_size;
}
/**
 * 描画時間を計算
 * @param int|string $psec
 * @return array
 */
function calcPtime ($psec): ?array {

	if(!ctype_digit((string)$psec)){
		return null;
	}

	$D = floor($psec / 86400);
	$H = floor($psec % 86400 / 3600);
	$M = floor($psec % 3600 / 60);
	$S = $psec % 60;

	$en_day = ($D>1) ? ' days ' : ' day ';
	$en_hour = ($H>1) ? ' hours ' : ' hour '; 
	$result=[
		'ja'=>
			($D ? $D.'日' : '')
			. (($D||$H) ? $H.'時間' : '')
			. (($D||$H||$M) ? $M.'分' : '')
			. $S.'秒'
			,
		'en'=>
			($D ? $D.$en_day : '')
			. (($D||$H) ? $H.$en_hour : '')
			. (($D||$H||$M) ? $M.' min ' : '')
			. $S.' sec'
		];
	return $result;
}
/**
 * 残り時間を計算
 * @param $sec
 * @return string
 */
function calc_remaining_time_to_close_thread (int $sec): string {
	global $en;

	$D = floor($sec / 86400);
	$H = floor($sec % 86400 / 3600);
	$M = floor($sec % 3600 / 60);

	if($D){
		$day = ($D>1) ? ' days' : ' day';
		$day = $en ? $day : '日';

		return (int)$D.$day;
	}
	if($H){
		$hour = ($H>1) ? ' hours' : ' hour'; 
		$hour = $en ? $hour : '時間';

		return  (int)$H.$hour;
	}
	$min = $en ? ' min' : '分';

	return  (int)$M.$min;
}

/**
 * pchかtgkrかchiかpsdか、それともファイルが存在しないかチェック
 * @param $filepath
 * @return string .pch, .tgkr, .chi, .psd, ブランク どれかが返ってくる
 */
function check_pch_ext (?string $filepath,array $options = []): string {
	
	$exts=[".pch",".tgkr",".chi",".psd"];

	foreach($exts as $i => $ext){

		if (is_file($filepath . $ext)) {
			if(!in_array(mime_content_type($filepath . $ext),["application/octet-stream","image/vnd.adobe.photoshop"])){
				return '';
			}
			return $ext;
		}
		if(!isset($options['upload']) && $i === 1){
			return '';
		}
	}
	return '';
}

/**
 * 古いスレッドへの投稿を許可するかどうか
 * @param string|null|int $postedtime
 * @return bool
 */
function check_elapsed_days (?string $postedtime): bool {
	global $elapsed_days;
	if(!$postedtime || !is_numeric($postedtime)){
		return true; // 投稿時間が不正な場合は許可
	}
	$postedtime=microtime2time($postedtime);//マイクロ秒を秒に戻す
	return $elapsed_days && $postedtime //古いスレッドのフォームを閉じる日数が設定されていたら
		? ((time() - (int)$postedtime) <= ((int)$elapsed_days * 86400)) // 指定日数以内なら許可
		: true; // フォームを閉じる日数が未設定なら許可
}

/**
 * スレッドを閉じるまでの残り時間
 * @param string|null|int $postedtime
 * @return string
 */
function time_left_to_close_the_thread (?string $postedtime): string {
	global $elapsed_days;
	if(!$elapsed_days || !$postedtime || !is_numeric($postedtime)){
		return '';
	}
	$postedtime=microtime2time($postedtime);//マイクロ秒を秒に戻す
	$timeleft=((int)$elapsed_days * 86400)-(time() - (int)$postedtime);
	//残り時間が60日を切ったら表示
	return ($timeleft<(60 * 86400)) ? 
	calc_remaining_time_to_close_thread($timeleft) : '';
}	
/**
 * マイクロ秒を秒に戻す
 * @param string|null|int $microtime
 * @return int
 */
function microtime2time($microtime): int {
	$microtime=(string)$microtime;
	$time = (strlen($microtime)>15) ? substr($microtime,0,-6) : substr($microtime,0,-3);
	$time = ctype_digit($time) ? $time : 0;
	return (int)$time;
}

/**
 * POSTされた値をログファイルに格納する書式にフォーマット
 * @param string|null $name
 * @param string|null $sub
 * @param string|null $url
 * @param string|null $com
 * @return array
 */
function create_formatted_text_from_post(?string $name,?string $sub,?string $url,?string $com): array {
	global $en,$name_input_required,$subject_input_required,$comment_input_required;

	$name = (string)$name;
	$sub = (string)$sub;
	$com = (string)$com;
	$url = (string)$url;

	if(trim($name) === ''||preg_match("/\A\s*\z/u",$name)) $name='';
	if(trim($sub) === ''||preg_match("/\A\s*\z/u",$sub))   $sub='';
	if(trim($com) === ''||preg_match("/\A\s*\z/u",$com)) $com='';
	$url = validated_url($url);
	$com=str_replace(["\r\n","\r"],"\n",$com);
	$com = preg_replace("/(\s*\n){4,}/u","\n",$com); //不要改行カット
	$com=str_replace("\n",'"\n"',$com);
	if($name === ''){
		if($name_input_required){
			error($en?'Please enter your name.':'名前がありません。');
		}else{
			$name='anonymous';
		}
	}
	if($sub === ''){
		if($subject_input_required){
			error($en?'Please enter subject.':'題名がありません。');
		}else{
			$sub= $en ? 'No subject':'無題';
		}
	}
	if($com === '' && $comment_input_required){
		error($en?'Please enter your comment.':'何か書いてください。');
	}
	$formatted_post=[
		'name'=>$name,
		'sub'=>$sub,
		'url'=>$url,
		'com'=>$com,
	];
	foreach($formatted_post as $key => $val){
		$formatted_post[$key]=str_replace(["\r\n","\n","\r","\t"],"",$val);//改行コード一括除去
	}
	return $formatted_post;

}

/**
 * PaintBBS NEOのpchかどうか調べる
 * @param string|null $src pchファイルのパス。nullまたは空文字の場合はfalseを返す。
 * @return bool pchファイルがPaintBBS NEOの形式であればtrue、そうでなければfalseを返す。
 */
function is_neo(?string $src): bool {
	if(!$src){
		return false;
	}
	$fp = fopen($src, "rb");
	if(!$fp){
		return false;
	}
	$is_neo=(fread($fp,3)==="NEO");
	closeFile($fp);
	return $is_neo;
}
/**
 * pchデータから幅と高さを取得
 * @param string|null $src pchファイルのパス。nullまたは空文字の場合はnullを返す。
 * @return array|null pchファイルから取得した幅と高さの配列。幅と高さが取得できない場合はnullを返す。
 */
function get_pch_size(?string $src): ?array {
	if(!$src){
		return null;
	}

	$fp = fopen($src, "rb");
	if(!$fp){
		return null;
	}

	$is_neo=(fread($fp,3)==="NEO");//ファイルポインタが3byte移動
	$pch_data=(string)bin2hex(fread($fp,5));
	closeFile($fp);
	if(!$is_neo || !$pch_data){
		return null;
	}
	$width=null;
	$height=null;
	$w0=hexdec(substr($pch_data,2,2));
	$w1=hexdec(substr($pch_data,4,2));
	$h0=hexdec(substr($pch_data,6,2));
	$h1=hexdec(substr($pch_data,8,2));
	if(!is_numeric($w0)||!is_numeric($w1)||!is_numeric($h0)||!is_numeric($h1)){
		return null;
	}
	$width=(int)$w0+((int)$w1*256);
	$height=(int)$h0+((int)$h1*256);
	if(!$width||!$height){
		return null;
	}
	return[(int)$width,(int)$height];
}

/**
 * pchファイルをコピー
 * @param string $temp_basepath 一時ファイルのパス。
 * @param string $time タイムスタンプ。
 * @return array 
 */
function copy_pch_file(string $temp_basepath,string $time): array {
	$pch_src='';
		// .pch, .tgkr, .chi, .psd, ブランク どれかが返ってくる
		if($pchext = check_pch_ext($temp_basepath,['upload'=>true])){
			$pch_src = $temp_basepath.$pchext;
			$pch_dst = IMG_DIR.$time.$pchext;
			if(copy($pch_src, $pch_dst)){
				chmod($pch_dst,0606);
			}
		}
		//litaChixのカラーセット
		$aco_src = $temp_basepath.".aco";
		$aco_dst = IMG_DIR.$time.".aco";
		if(is_file($aco_src)){
			if(copy($aco_src, $aco_dst)){
				chmod($aco_dst,0606);
			}
		}
		return [$pchext,$pch_src,$aco_src];
}

/**
 * ini_getで取得したサイズ文字列をMBに変換
 * @param string $key 
 */
function ini_get_size_mb(string $key): float {
	if (!function_exists('ini_get')) return 0;

	$val = trim(ini_get($key));//前後の空白を削除

	if ($val === '') return 0.0;

	// もし完全に数字だけなら、「バイト単位」
	if (is_numeric($val)) {
			return (float)$val / 1024 / 1024;
	}

	$unit = strtoupper(substr($val, -1));
	$num = trim(substr($val, 0, -1));

	//（数字または小数）かチェック
	if (!is_numeric($num)) {
			return 0.0; // 数字部分が無効な場合は0.0を返す
	}

	$num = (float)$num; // 浮動小数点数に変換

	switch ($unit) {// 単位の変換
			case 'G':
					return ($num * 1024);	// GB → MB
			case 'M':
					return $num;						// MB → MB
			case 'K':
					return ($num / 1024);	// KB → MB
			case 'B':
					return ($num / 1024 / 1024);	// バイト → MB
			default:
					return ($num / 1024 / 1024); // 単位なし → バイトとして処理
	}
}

/**
 * サーバーに投稿可能な最大ファイルサイズを取得 単位MB 
 */
function get_upload_max_filesize(): float {
	$upload_max = ini_get_size_mb('upload_max_filesize');
	$post_max = ini_get_size_mb('post_max_size');
	//0、-1は無制限
	if ($upload_max <= 0) return max($post_max, 0.0);
	if ($post_max <= 0) return $upload_max;
	return min($upload_max, $post_max);
}

/**
 * 使用するペイントアプリの配列化 
 */
function app_to_use(): array {
	global $use_paintbbs_neo,$use_chickenpaint,$use_klecs,$use_tegaki,$use_axnos;
		$arr_apps=[];
		if($use_paintbbs_neo){
			$arr_apps[]='neo';
		}
		if($use_chickenpaint){
			$arr_apps[]='chi';
		}
		if($use_klecs){
			$arr_apps[]='klecks';
		}
		if($use_tegaki){
			$arr_apps[]='tegaki';
		}
		if($use_axnos){
			$arr_apps[]='axnos';
		}
		return $arr_apps;
	}

/**
 * パスワードを5回連続して間違えた時は拒絶 
 */
function check_password_input_error_count(): void {
	global $second_pass,$en,$check_password_input_error_count;
	if(!$check_password_input_error_count){
		return;
	}
	$file=__DIR__.'/template/errorlog/error.log';
	$userip = get_uip();
	check_dir(__DIR__.'/template/errorlog/',0700);
	$arr_err=is_file($file) ? file($file):[];
	if(count($arr_err)>=5){
		error($en?'Rejected.':'拒絶されました。');
	}
	if(!is_adminpass(filter_input_data('POST','adminpass'))){

		$errlog=$userip."\n";
		file_put_contents($file,$errlog,FILE_APPEND);
		chmod($file,0600);
	}else{
		safe_unlink($file);
	}
}

/**
 * 優先言語のリストをチェックして対応する言語があればその翻訳されたレイヤー名を返す
 */
function getTranslatedLayerName(): string {
	$acceptedLanguages = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
	$languageList = explode(',', $acceptedLanguages);

	foreach ($languageList as $language) {
		$language = strtolower(trim($language));
		if (strpos($language, 'ja') === 0) {
			return "レイヤー";
		}
		if (strpos($language, 'en') === 0) {
			return "Layer";
		}
		if (strpos($language, 'zh-tw') === 0) {
			return "圖層";
		}
		if (strpos($language, 'zh-cn') === 0) {
			return "图层";
		}
		if (strpos($language, 'ko') === 0) {
			return "레이어";
		}
		if (strpos($language, 'fr') === 0) {
			return "Calque";
		}
		if (strpos($language, 'de') === 0) {
			return "Ebene";
		}
	}

	return "Layer";
}

/**
 * filter_input のラッパー関数
 * @param string $input
 * @param string $key
 * @param int $filter 
 */
function filter_input_data(string $input, string $key, int $filter=FILTER_UNSAFE_RAW) {
	// $_GETまたは$_POSTからデータを取得
	$value = null;
	if ($input === 'GET') {
			$value = filter_input(INPUT_GET, $key, $filter);
	} elseif ($input === 'POST') {
			$value = filter_input(INPUT_POST, $key, $filter);
	} elseif ($input === 'COOKIE') {
			$value = filter_input(INPUT_COOKIE, $key, $filter);
	}
		return $value;
}

/**
 * 不正なクエリパラメータの時は 403 Forbiddenを返す
 * @param array $allowed_keys
 */
function validateQueryParameters($allowed_keys=[]): void {

	$gets=filter_input_array(INPUT_GET) ?? [];

	// 不正なキーを抽出
	$invalid_keys=[];
	if(!empty($allowed_keys)){
		$invalid_keys = array_diff_key($gets, $allowed_keys);
	}

	$resno=filter_input_data('GET','resno',FILTER_VALIDATE_INT);
	$no=filter_input_data('GET','no',FILTER_VALIDATE_INT);
	$page=filter_input_data('GET','page',FILTER_VALIDATE_INT);
	$id=filter_input_data('GET','id',FILTER_VALIDATE_INT);
	$resid=filter_input_data('GET','resid',FILTER_VALIDATE_INT);
	$res_catalog=filter_input_data('GET','res_catalog',FILTER_VALIDATE_BOOLEAN);
	$misskey_note=filter_input_data('GET','misskey_note',FILTER_VALIDATE_BOOLEAN);
	//フィルタが失敗した時はfalse
	if(
		!empty($invalid_keys)||
		$resno===false||
		$no===false||
		$page===false||
		$id===false||
		$resid===false||
		$res_catalog===false||
		$misskey_note===false
	)
	{
			header("HTTP/1.1 403 Forbidden");
			exit();
	}
}

/**
 * UTF-8である事を保証。
 * `/u` 付きの preg_* は、UTF-8として扱えない値の時に
 * null や false を返し正規表現によるチェックができなくなるため
 * UTF-8として扱えない値の時は 403 を返し拒絶する。
 * @param array $texts 検証する値の配列
 * @return void
 */
function validateTextEncoding(array $texts): void {

	foreach ($texts as $text) {
		if (!mb_check_encoding($text, 'UTF-8')) {
			header("HTTP/1.1 403 Forbidden");
			exit();
		}
	}
}

/**
 * SQLインジェクションを検知した時は 403 Forbiddenを返す
 */
function rejectSqlInjectionAttempt(): void {

	$gets=filter_input_array(INPUT_GET) ?? [];

	// SQLインジェクション検知パターン
	$suspiciousPattern = '/(and\s+and|or\s+or|cast\s*\(.*as\s+(numeric|int|varchar|char)|union\s+(all\s+)?select|select\s+.*[(,].*\s+from|--\s+-|;.*--|\/\*!?\d*\s*(select|union|concat|extractvalue|updatexml)|\b(extractvalue|updatexml)\s*\(|\b(sleep|benchmark)\s*\(\s*\d)/';
	$keywords = ['and and', 'or or', 'cast(', 'union select', 'union all select', 'select ', '--', '/*!', 'extractvalue', 'updatexml', 'sleep(', 'benchmark('];

	$hasSuspiciousValue = false;

	foreach ($gets as $value) {
			if (!is_string($value)) continue;
			$lower = strtolower($value);
			foreach ($keywords as $kw) {
					if (strpos($lower, $kw) !== false) {
							if (preg_match($suspiciousPattern, $lower)) {
									$hasSuspiciousValue = true;
									break 2;
							}
					}
			}
	}

	if($hasSuspiciousValue){
			header("HTTP/1.1 403 Forbidden");
			exit();
	}
}

/**
 * IPアドレスとホスト名を取得するクラス
 */
class CheckIp
{

	public string $ip;
	public string|false $host;

	public function __construct()
	{
		$this->ip = $this->get_user_ip();
		$this->host = $this->ip ? gethostbyaddr($this->ip) : '';
	}
	/**
	 * ユーザーip 
	 * @return string $ip
	 */
	private function get_user_ip(): string
	{
		$ip = $_SERVER["HTTP_CLIENT_IP"] ?? '';
		$ip = $ip ?: ($_SERVER["HTTP_INCAP_CLIENT_IP"] ?? '');
		$ip = $ip ?: ($_SERVER["HTTP_X_FORWARDED_FOR"] ?? '');
		$ip = $ip ?: ($_SERVER["REMOTE_ADDR"] ?? '');
		if (strstr($ip, ', ')) {
			$ips = explode(', ', $ip);
			$ip = $ips[0];
		}
		if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
			return '';
		}
		return $ip;
	}
	/**
	 * ホスト名が逆引きできないIPアドレスかどうかチェック
	 * @return bool true:逆引きできないIPアドレス false:逆引きできるIPアドレス
	 */
	public function has_no_reverse_dns_ipv4(): bool
	{
		//ホスト取得
		if ($this->host === $this->ip) { //ホスト名がipアドレスになる場合は
			if (!$this->ip || filter_var($this->ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
			) {
				//IPv4アドレスでホスト名逆引き不可の場合
				return true;
			}
		}
		return false;
	}
}
