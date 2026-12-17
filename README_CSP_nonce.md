# CSP nonceを有効にした時のテンプレートの記述方法

## CSP nonceとは

MDNでは、`nonce` 属性について次のように説明されています。

> `nonce` グローバル属性は、 これは暗号化ノンス ("number used once") を定義するコンテンツ属性で、コンテンツセキュリティポリシーが指定された要素に対して読み取りを許可するかどうかを決定するために使用することができます。

出典: [HTML nonce グローバル属性 - HTML | MDN](https://developer.mozilla.org/ja/docs/Web/HTML/Reference/Global_attributes/nonce)

サーバがアクセスのたびに使い捨ての値を作り、インラインスクリプトは、その値が一致するものだけを実行します。  
XSS（クロスサイトスクリプティング）で不正なスクリプトを埋め込まれても、攻撃者にはnonceの値がわからないため不正なスクリプトの実行をブロックできます。

## テンプレートの書き方

`config.php`で
```php
//CSP nonceを使用してインラインのJavascriptの実行を制限する
// する: true しない: false

$use_csp_nonce = true;
```
に設定して、CSP nonceを有効にする時は以下のようにテンプレートを記述する必要があります。  

### インラインスクリプト
`<script>` タグに `nonce` 属性を追加します。

```php
<script nonce="<?= h($csp_nonce ?? "") ?>">
	console.log("実行されます");
</script>
```

- `nonce` が無いインラインスクリプトはブロックされます。
- nonceの値はアクセスのたびに変わります。固定された文字列は使用できません。

### 外部ファイルのスクリプト
自サイトのファイルは、そのまま読み込めます。

```php
<script src="<?= h($skindir) ?>js/example.js"></script>
```

外部サイトのファイルを読み込む時は、`config.php` の許可リストに「`https://ドメイン名`」を追加します。

```php
// 許可リスト
// カンマ区切りで複数指定可
$csp_allow_hosts = [
	'https://www.googletagmanager.com', // Google Analytics
	'https://cdn.jsdelivr.net', // CDNの例
];
```

### Googleアナリティクス
インラインの `<script>` には `nonce` が必要です。

```php
<script async src="https://www.googletagmanager.com/gtag/js?id=測定ID"></script>
<script nonce="<?= h($csp_nonce ?? "") ?>">
	window.dataLayer = window.dataLayer || [];
	function gtag(){dataLayer.push(arguments);}
	gtag('js', new Date());
	gtag('config', '測定ID');
</script>
```

### イベントハンドラ属性
`onclick` などの属性は、`nonce` を付けても実行できません。`addEventListener` に書き換えます。

書き換え前:

```html
<button type="button" id="example_button" onclick="hello()">ボタン</button>
```

書き換え後:

```php
<button type="button" id="example_button">ボタン</button>
<script nonce="<?= h($csp_nonce ?? "") ?>">
	document.getElementById("example_button")?.addEventListener("click", () => {
		alert("こんにちは");
	});
</script>
```

`href="javascript:..."` のリンクもブロックされます。

### CSSの読み込みで使用される `onload`
次のようなCSSの読み込み方も、`onload` がイベントハンドラ属性のためブロックされます。  
結果、CSSが適用されなくなります。  
表示が崩れ、アイコンが表示されなくなるなどの問題が発生します。

```html
<link rel="preload" as="style" href="template/basic/icomoon/style.css" onload="this.rel='stylesheet'">
```

通常のスタイルシートの読み込みに書き換えてください。

```html
<link rel="stylesheet" href="template/basic/icomoon/style.css">
```

### `<base>` タグによる基準URLの書き換え
`base-uri` は、nonceとは別のCSPの項目ですが、Petit Noteでは、CSP nonceを有効にした時に、あわせて `base-uri 'none'` を指定しているため、`href` 付きの `<base>` タグは使えなくなります。  
`<base>` は、ページ内のすべての相対URL（`lib/jquery.min.js` など）の基準を変えるタグで、悪意のあるHTMLが挿入されたときに、スクリプトなどの読み込み先を他のサイトに変えられる危険があるためです。
  
ブロックされる例:

```html
<base href="https://example.com/">
<base href="/sub/">
```

`href` を指定しない `<base target="_blank">` は使えます。リンクをすべて新しいタブで開く用途なら、そのまま使えます。

```html
<base target="_blank">
```

`href` を指定して使っていた場合は、`<base>` を削除して、各URLを、絶対URLか、ページから見た相対URLに書き換えてください。

### `<object>`・`<embed>`・`<applet>` によるプラグインの読み込み
`object-src` は、nonceとは別のCSPの項目ですが、Petit Noteでは、CSP nonceを有効にした時に、あわせて `object-src 'none'` を指定しているため、`<object>`、`<embed>`、`<applet>` による、プラグインなどの読み込みはできなくなります。   
FlashやJavaアプレットのような、ブラウザのプラグインが動く仕組みを、悪用されないようにするためです。
  
ブロックされる例:  

```html
<object data="example.swf" type="application/x-shockwave-flash"></object>
<embed src="example.swf" type="application/x-shockwave-flash">
<applet code="Example.class" width="300" height="200"></applet>
```

ブラウザ内蔵のPDFビューアなどを `<object>` や `<embed>` で埋め込んでいる場合も、対象になることがあります。   
その場合は、通常のリンクにするか、`<iframe>` に書き換えてください。  

```html
<a href="example.pdf">PDFを開く</a>
```

### お絵かき画面
ペイントツールの画面にはCSP nonceを適用していないため、これらの書き換えは不要です。
