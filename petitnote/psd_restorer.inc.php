<?php
//Petit Note (c)さとぴあ @satopian 2021-2026 MIT License
//https://paintbbs.sakura.ne.jp/

$psd_restorer_inc_ver = 20270102;
/**
 * PSDのZIP圧縮されたレイヤーをRLE圧縮に戻す
 */
class psd_compression_restorer {

	/**
	 * ペイントツールで読み込めるようにするためZIP圧縮したレイヤーをRLE圧縮にもどす。
	 * 対象外の形式や壊れたデータは、そのまま返す。
	 */
	public static function restore(string $psd): string {
		// PSD(バージョン1)以外は変換しない
		if(substr($psd,0,6) !== "8BPS\x00\x01"){
			return $psd;
		}
		$pos = 26; //ヘッダ
		$pos += 4 + self::uint32($psd,$pos); //カラーモードデータ
		$pos += 4 + self::uint32($psd,$pos); //画像リソース

		$section_pos = $pos; //レイヤーとマスクの情報
		$section_len = self::uint32($psd,$pos);
		$info_len = self::uint32($psd,$pos+4);
		if(!$section_len || !$info_len){
			return $psd;
		}
		$info_end = $pos + 8 + $info_len;
		if($info_end > strlen($psd)){
			return $psd;
		}
		$pos += 8;

		$count = abs(self::int16($psd,$pos));
		$pos += 2;

		//レイヤーの記録を読み、チャンネルの大きさと長さの位置を控える
		$channels = [];
		for($i = 0; $i < $count; ++$i){
			if($pos + 18 > $info_end){
				return $psd;
			}
			$rect = self::rect_size($psd,$pos);
			$num = self::int16($psd,$pos+16);
			$pos += 18;
			$list = [];
			for($c = 0; $c < $num; ++$c){
				$list[] = [
					'id' => self::int16($psd,$pos),
					'len_pos' => $pos+2,
					'len' => self::uint32($psd,$pos+2),
					'size' => $rect,
				];
				$pos += 6;
			}
			$pos += 12; //合成モード、不透明度など
			$extra_len = self::uint32($psd,$pos);
			$pos += 4;
			//レイヤーマスクは、レイヤーとは大きさが違う
			$mask_size = self::uint32($psd,$pos) >= 16 ? self::rect_size($psd,$pos+4) : [0,0];
			foreach($list as $channel){
				if($channel['id'] < -1){
					$channel['size'] = $mask_size;
				}
				$channels[] = $channel;
			}
			$pos += $extra_len;
		}

		$records = substr($psd, $section_pos+8, $pos-($section_pos+8));
		$data = '';
		foreach($channels as $channel){
			if($pos + $channel['len'] > $info_end){
				return $psd;
			}
			$block = substr($psd,$pos,$channel['len']);
			$pos += $channel['len'];

			[$width,$height] = $channel['size'];
			// 2 = ZIP圧縮
			if($channel['len'] >= 2 && self::int16($block,0) === 2 && $width > 0 && $height > 0){
				//大きすぎるものは、メモリ不足を避けるため変換しない
				if($width * $height > 5000 * 5000){
					return $psd;
				}
				$raw = @gzuncompress(substr($block,2), $width * $height);
				if($raw === false || strlen($raw) !== $width * $height){
					return $psd;
				}
				$block = self::rle_encode($raw,$width);
				$records = substr_replace($records, pack('N',strlen($block)), $channel['len_pos']-($section_pos+8), 4);
			}
			$data .= $block;
		}

		$info = $records.$data;
		$info .= str_repeat("\x00", (4 - strlen($info) % 4) % 4);

		$rest = substr($psd, $info_end, $section_pos + 4 + $section_len - $info_end);
		$section = pack('N',strlen($info)).$info.$rest;

		return substr($psd,0,$section_pos)
			.pack('N',strlen($section)).$section
			.substr($psd, $section_pos + 4 + $section_len);
	}

	/**
	 * 1チャンネル分の画素を、RLE(PackBits)圧縮にする
	 */
	private static function rle_encode(string $raw, int $width): string {
		$counts = '';
		$rows = '';
		foreach(str_split($raw,$width) as $row){
			// 同じ値の連続、または、連続しない値の並び (どちらも128バイトまで)
			preg_match_all('/(.)\1{1,127}|(?:(.)(?!\2)){1,128}/s', $row, $matches);
			$packed = '';
			foreach($matches[0] as $part){
				$len = strlen($part);
				$packed .= ($len > 1 && $part[0] === $part[1])
					? chr(257 - $len).$part[0]
					: chr($len - 1).$part;
			}
			$counts .= pack('n',strlen($packed));
			$rows .= $packed;
		}
		return pack('n',1).$counts.$rows; // 1 = RLE圧縮
	}

	private static function uint32(string $data, int $pos): int {
		return (int)(unpack('N', substr($data,$pos,4))[1] ?? 0);
	}

	private static function int16(string $data, int $pos): int {
		$value = (int)(unpack('n', substr($data,$pos,2))[1] ?? 0);
		return $value > 0x7fff ? $value - 0x10000 : $value;
	}

	/**
	 * 上、左、下、右の順の矩形から [幅, 高さ] を返す
	 */
	private static function rect_size(string $data, int $pos): array {
		$v = [];
		for($i = 0; $i < 4; ++$i){
			$n = self::uint32($data, $pos + $i * 4);
			$v[] = $n > 0x7fffffff ? $n - 0x100000000 : $n;
		}
		return [$v[3] - $v[1], $v[2] - $v[0]];
	}
}
