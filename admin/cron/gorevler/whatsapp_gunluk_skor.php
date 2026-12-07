<?php
/**
 * Gorev: WhatsApp Günlük Ciro Skoru
 *
 * Gorev kodu: whatsapp_gunluk_skor
 * Parametreler:
 *   tarih    (text) — boş: bugün. Dolu: o günün tamamı (GG.AA.YYYY)
 *   onizleme (bool) — açıkken mesaj gönderilmez, skor yalnız çıktıya yazılır
 *
 * Aralıkta satış yoksa mesaj gönderilmez. Uyarılar (listede olmayan kişi,
 * düzenlenmiş mesaj, hata) gruba değil skor_uyari_jid adresine gider.
 *
 * Önerilen zamanlama: 0 17,22 * * *   ·   TelafiEt = 1 (1 saat)   ·   MaxSureSn >= 600
 *
 * @see admin/includes/WhatsappSkor.php
 */

if (!defined('CRON_SISTEMI')) exit('Dogrudan calistirilamaz.');

require_once __DIR__ . '/../../includes/WhatsappBot.php';
require_once __DIR__ . '/../../includes/WhatsappSkor.php';

function gorev_whatsapp_gunluk_skor(array $params, $db): array
{
    $bot      = new WhatsappBot($db);
    $skor     = new WhatsappSkor($db, $bot);
    $onizleme = !empty($params['onizleme']);
    $hat      = $bot->ayar('skor_instance_kod');
    $cikti    = '';

    $uyar = function (string $metin) use ($bot, $hat, $onizleme) {
        $jid = $bot->ayar('skor_uyari_jid');
        if (!$onizleme && $jid !== '') $bot->gonder($jid, "⚠️ Günlük skor\n\n" . $metin, 'GRUP', $hat);
    };

    try {
        [$bas, $bitis] = $skor->aralik(trim((string)($params['tarih'] ?? '')));
        $cikti .= '[ARALIK] ' . date('d.m.Y H:i', $bas) . ' - ' . date('d.m.Y H:i', $bitis) . "\n";

        $sonuc = $skor->satislariTopla($bas, $bitis);
        $cikti .= "[MESAJ] {$sonuc['mesaj_sayisi']} mesaj, " . count($sonuc['satislar']) . " satis\n";
        foreach ($sonuc['satislar'] as $s) {
            $cikti .= '  ' . date('d.m H:i', $s['zaman']) . " | {$s['ad']} | {$s['isletme']} | {$s['adet']} | "
                    . $skor->para($s['tutar'], $s['para_birimi']) . "\n";
        }
        foreach ($sonuc['uyarilar'] as $u) $cikti .= "  [UYARI] {$u}\n";

        if ($sonuc['uyarilar']) $uyar(implode("\n\n", $sonuc['uyarilar']));

        $metin = $skor->metin($sonuc['satislar']);
        if ($metin === '') {
            return ['durum' => 1, 'sonuc' => 'Satış yok, skor gönderilmedi', 'cikti' => $cikti];
        }
        $cikti .= "\n{$metin}\n";

        $ozet = count($sonuc['satislar']) . ' satış, ' . count($sonuc['uyarilar']) . ' uyarı';
        if ($onizleme) {
            return ['durum' => 1, 'sonuc' => "Önizleme: {$ozet}", 'cikti' => $cikti];
        }

        $hedef = $bot->ayar('skor_hedef_jid');
        if ($hedef === '') throw new RuntimeException('skor_hedef_jid ayarı boş.');

        $g = $bot->gonder($hedef, $metin, 'GRUP', $hat);
        if (!$g['success']) throw new RuntimeException('Skor gönderilemedi: ' . $g['message']);

        return ['durum' => 1, 'sonuc' => "Skor gönderildi: {$ozet}", 'cikti' => $cikti];

    } catch (Throwable $e) {
        $uyar('Skor üretilemedi: ' . $e->getMessage());
        return ['durum' => 2, 'sonuc' => $e->getMessage(), 'cikti' => $cikti . '[HATA] ' . $e->getMessage() . "\n"];
    }
}
