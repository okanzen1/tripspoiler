<?php

return [
    'meta_title' => 'TripSpoiler\'ı Claude ve ChatGPT\'de kullanın | TripSpoiler',
    'meta_description' => 'TripSpoiler\'ı Claude ya da ChatGPT\'ye bağlayın: şehir geziniz için turları, biletleri ve rehberleri yapay zekâ asistanınızın içinde bulun. Ücretsiz, hesap gerekmez.',
    'eyebrow' => 'Yapay zekâ asistanları',
    'title' => 'Yapay zekâ asistanında TripSpoiler',
    'desc' => 'Claude\'a ya da ChatGPT\'ye bir şehirde ne yapılacağını sor; seçtiğimiz turlar, biletler ve rehberler TripSpoiler sayfasının bağlantısıyla gelsin.',
    'updated' => 'Son güncelleme',
    'toc' => 'Bu sayfada',
    'summary_title' => 'Kısaca',
    's1' => 'Ücretsiz, hesap ya da giriş gerekmez.',
    's2' => 'Sadece okur: yalnızca tripspoiler.com\'da yayında olanı arar.',
    's3' => '12 dilde çalışır.',
    's4' => 'Aramalarını saklamayız.',
    'sections' => [
        'what' => ['Ne yapar', "TripSpoiler bağlayıcısı, gezi planlarken yapay zekâ asistanının sitemizde arama yapmasını sağlar. Şunları yapabilir:\n- bir şehirde ya da bir yer için tur, sıra beklemeden bilet, şehir kartı ve sesli rehber bulur,\n- birini açıp neyin dahil olduğunu, buluşma yerini, iptal koşullarını ve sık sorulanları anlatır,\n- pratik cevaplar için rehber yazılarımızda ve yer sayfalarımızda arar (havalimanından şehre ulaşım, açılış saatleri, kıyafet kuralı, gezi planı),\n- hangi şehirleri kapsadığımızı listeler.\nHer cevapta TripSpoiler sayfasının bağlantısı vardır; ayrıntıyı ve uygunluğu orada görebilirsin."],
        'claude' => ['Claude\'a ekle', "TripSpoiler Claude bağlayıcı dizinindeyse Ayarlar › Bağlayıcılar › Bağlayıcılara göz at'ı aç, TripSpoiler'ı ara ve Bağlan'ı seç.\nElle eklemek için Ayarlar › Bağlayıcılar › Özel bağlayıcı ekle'yi aç ve şunu yaz:\n- Ad: TripSpoiler\n- Uzak MCP sunucu adresi: https://admin.tripspoiler.com/mcp/site\nGiriş gerekmez. Sonra sohbette bağlayıcıyı aç ve bir seyahat sorusu sor."],
        'chatgpt' => ['ChatGPT\'de kullan', "TripSpoiler uygulaması ChatGPT uygulama dizininde yayınlanınca orada adıyla bulabilirsin.\nO zamana kadar geliştirici modu açık ChatGPT kullanıcıları özel uygulama olarak ekleyebilir: yeni bir uygulama ya da bağlayıcı oluştur, sunucu adresi olarak https://admin.tripspoiler.com/mcp/site yaz ve kimlik doğrulama olarak 'yok'u seç."],
        'tools' => ['Araçlar', "- Şehirleri listele (list_cities): kapsadığımız şehirler, ülke, tur sayısı ve şehir rehberi bağlantısı.\n- Tur ve bilet ara (search_activities): sözcük ve/veya şehirle; ad, şehir, süre, kısa özet ve sayfa bağlantısı.\n- Tur ayrıntısı (get_activity): açıklama, öne çıkanlar, dahil olan ve olmayanlar, buluşma yeri, bilinmesi gerekenler, iptal, sık sorulanlar ve sayfa bağlantısı.\n- Rehber ara (search_guides): blog yazıları ve yer rehberleri, istersen tek bir şehirde.\nTüm araçlar sadece okur. Her biri isteğe bağlı dil kodu alır (en, de, fr, es, it, pt, ru, tr, ar, ja, ko, zh)."],
        'prompts' => ['Örnek sorular', "- Prag'da ne yapabilirim? Birkaç tur ve bilet göster.\n- Roma'da sesli rehberli Kolezyum bileti var mı?\n- Prag havalimanından şehir merkezine nasıl giderim?\n- Vltava tekne turunda neler dahil, nerede buluşuyoruz?\n- TripSpoiler hangi şehirleri kapsıyor?"],
        'data' => ['Bilgilerin', "Asistan bize yalnızca arama sözcüklerini, dili ve açtığın tur ya da rehberi gönderir. Adını, e-postanı, sohbet geçmişini ya da hesap bilgilerini almayız. Bu aramaları saklamayız, reklam için kullanmayız. IP adresin, çok fazla isteği sınırlamak için bir dakika kullanılır. Ayrıntılar gizlilik politikamızda: https://tripspoiler.com/tr/privacy"],
        'limits' => ['Bilinmesi gerekenler', "- Fiyat ve uygunluk değişir; bu yüzden bağlayıcı fiyat vermez, bağlantıdaki sayfada bak.\n- Rezervasyon asistanın içinde değil, partnerlerimizin sitesinde yapılır. Komisyon alabiliriz; fiyat değişmez.\n- Kullanıcı başına dakikada 60 istek sınırı vardır.\n- Sorun ya da soru için info@tripspoiler.com'a yaz ya da iletişim sayfamızı kullan."],
    ],
    'contact_title' => 'Bir şey çalışmıyor mu?',
    'contact_text' => 'Hangi asistanı kullandığını ve ne sorduğunu yaz; bir iş günü içinde cevap veririz.',
    'contact_button' => 'Bize yaz',
];
