# お絵かき掲示板PHPスクリプト Petit Note
- 1スレッド1ログファイル形式のスレッド式の画像掲示板です。  
- PaintBBS NEO,tegaki.js,litaChix,Klecksが使えるお絵かき掲示板です。

## English version is here
- [Petit Note EN](https://github.com/satopian/Petit_Note_EN) 

##  動作環境
- PHP7.4以上の環境が必要です。  
PHP7.4,PHP8.6で動作確認しています。  
PHP8.2-PHP8.6での使用を推奨します。 

## Petit Noteを使った交流サイト

- [お絵かき掲示板交流サイト Petit Note](https://paintbbs.sakura.ne.jp/)  

## DEMO
- [Petit Note サンプル掲示板](https://paintbbs.sakura.ne.jp/cgi/neosample/petitnote/)  

# お絵かき掲示板PHPスクリプト Petit Note のダウンロードと設置

## ダウンロード

- [リリース](https://github.com/satopian/Petit_Note/releases/latest)から安定版をダウンロードできます。

### 設置方法

- 設置するサーバのPHPのバージョンが7.4以上になっている事を確認します。
- [リリース](https://github.com/satopian/Petit_Note/releases/latest)のページの一番下からzipファイルをダウンロードします。
- `petitnote`フォルダ内の`config.php`の管理者パスワードを他の人にはわからないパスワードに変更します。
- `petitnote`フォルダをアップロードします。
- サーバ上の`petitnote`ディレクトリにブラウザでアクセスすると設置が完了します。

#### 設置しても動作しない場合

#### パーミッションを手動で設定すると動作しなくなる事があります。
- 設置時にディレクトリやファイルのパーミッションを変更すると正常に動作しない事があります。  
必要なディレクトリの作成･パーミッションの設定はPHPスクリプトが自動的に行います。
#### PHPのバージョンがPHP7.4未満の時は500エラーになります。
- PHPのバージョンが7.4未満の時は500エラーになります。  
PHPのバージョンが切り替え可能な場合はPHP7.4以上への変更をお願いします。  
このスクリプトの動作環境はPHP7.4-PHP8.xです。
#### template/ ディレクトリのcssが表示されない時は。
- 設置したサーバによっては、同梱している.htaccessが原因でエラーになる事があります。  
その場合は`petitnote/` ディレクトリ、`petitnote/template/`ディレクトリにある`.htaccess`を削除すると動作するようになります。  
ただし、問題なく動作している場合は削除してはいけません。このファイルはセキュリティリスクを低減させるためのものです。 

#### それでも動作しない場合は

[設置サポート掲示板](https://paintbbs.sakura.ne.jp/cgi/neosample/support/)をご利用ください。

  
![image](https://user-images.githubusercontent.com/44894014/134553433-d50e05be-a483-4b94-a575-3cead96b6720.png)

## BBSNoteやPOTI-boardのログファイルをPetit Noteで使うためのログコンバータ

- [Petit Note プラグイン](https://github.com/satopian/PetitNote_plugin)  

BBSNoteとPOTI-boardのログファイルをPetit Note形式に変換できます。  
ただし新しく設置したPetit Noteで変換したログを使う事しかできません。   
変換して新しくできたログファイルで上書きすると既存の投稿は消えてしまいますのでご注意ください。

## コンテンツセキュリティポリシーのnonceに対応
バージョン5で、コンテンツセキュリティポリシー(以下CSP)のnonceに対応しました。  
### CSP nonceとは

MDNでは、`nonce` 属性について次のように説明されています。

> `nonce` グローバル属性は、 これは暗号化ノンス ("number used once") を定義するコンテンツ属性で、コンテンツセキュリティポリシーが指定された要素に対して読み取りを許可するかどうかを決定するために使用することができます。

出典: [HTML nonce グローバル属性 - HTML | MDN](https://developer.mozilla.org/ja/docs/Web/HTML/Reference/Global_attributes/nonce)  

サーバがアクセスのたびに使い捨ての値を作り、インラインスクリプトは、その値が一致するものだけを実行します。  
XSS（クロスサイトスクリプティング）で不正なスクリプトを埋め込まれても、攻撃者にはnonceの値がわからないため不正なスクリプトの実行をブロックできます。  

CSP nonceは初期設定では無効です。`config.php` で `$use_csp_nonce = true;` に設定する事で有効になります。  
CSP nonceを有効にするとXSSによってスクリプトを注入されてもそのスクリプトの実行を止める事ができますが、テンプレートの記述方法もnonce対応にする必要があります。  
安全と面倒はトレードオフです。  
そのため、記述方法をまとめたページを作成しました。  
なお、最新バージョンのデフォルトのテンプレートをそのまま使用する場合は、テンプレートを書き換える必要はありません。  
すべて対応済みです。  
以下のマニュアルは、テンプレートに手を加えて使用する時の記述方法です。  
CDNやGoogle Analyticsのタグを追加する場合は、以下の記述方法に従うとともに、読み込み元を `config.php` の許可リストに「`https://ドメイン名`」の形式で登録する必要があります。

```php
// 許可リスト
// カンマ区切りで複数指定可
$csp_allow_hosts = [
	'https://www.googletagmanager.com', // Google Analytics
	'https://cdn.jsdelivr.net', // CDNの例
];
```

- [CSP nonceを有効にした時のテンプレートの記述方法](./README_CSP_nonce.md)

## 履歴
最新情報は[リリースノート](https://github.com/satopian/Petit_Note/releases/latest)に記載しています。  
  
- [2026/01/04 - ](./chengelog/2026.md)
- [2025/1/1 - 2025/12/31](./chengelog/2025.md)
- [2024/01/07 - 2024/12/24](./chengelog/2024.md)
- [2023/01/02 - 2023/12/30](./chengelog/2023.md)
- [2022/01/06 - 2022/12/27](./chengelog/2022.md)
- [2021/09/03 - 2021/12/05](./chengelog/2021.md)
