# XenForo 2.3 için Profil Mesajları Denetimi

Türkçe | **[English](README.md)**

Üyeler profil mesajlarını ve yorumlarını silebilir ya da düzenleyebilir, ama moderatörler orada ne yazdığını görmeye devam eder. Normal bir üyenin yaptığı her silme ve düzenleme bir denetim kaydına kopyalanır. Moderatörler bu kaydı onaylayabilir, üyeyi uyarabilir, içeriği geri getirebilir ya da not bırakabilir.

Eklenti, üyelerin profillerde iletişim bilgisi, hakaret gibi yasak içerik paylaşıp moderatör görmeden sildiği topluluklar için yapıldı.

- **Geliştirici:** FehmiDogru.js
- **Eklenti kimliği:** `fdjs/ProfilePostsModeration`
- **Sürüm:** 2.0.0
- **Gereksinimler:** XenForo 2.3.0+, PHP 7.2+

---

## Özellikler

- **Silme kaydı:** Üye bir profil mesajını ya da yorumunu sildiğinde metin, yazdığı silme nedeni, yazan, hangi profilde olduğu ve zamanı saklanır. Hem yumuşak hem kalıcı silmeler yakalanır.
- **Düzenleme kaydı ve sınırlı düzenleme hakkı:** Her düzenlemede eski ve yeni metin saklanır. Bir mesajın ya da yorumun kaç kez düzenlenebileceği gruba bağlı bir izindir (örneğin yeni üyeler 0, üyeler 1, kıdemli üyeler 3, ekip sınırsız). Sınır dolunca *Düzenle* bağlantısı kaybolur, sunucu da düzenlemeyi reddeder.
- **Moderatörler ve yöneticiler** hiçbir zaman kayda alınmaz ve sınırlanmaz.
- **Denetim sayfaları:** *Moderatör → Moderatör araçları → Profil mesajı denetimi* altında. Silinen ve düzenlenen içerik için ayrı sekmeler, her birinde *Bekleyen* / *İncelenen* alt sekmeleri var. Mesajlar ve yorumlar aynı listede, etiketle ayrılarak görünür.
- **Her kayıtta yapılabilecekler:**
  - **Onayla:** Kaydı kapatır. Toplu onay da var.
  - **Uyar:** XenForo'nun kendi uyarı formunu açar (içerik duruyorsa içerik için, yoksa üye için). Uyarı kaydedilince kayıt kendiliğinden *Uyarıldı* olur.
  - **Geri getir:** Silineni geri açar (kalıcı silinmişse yeniden oluşturur) ya da düzenlemeyi eski metne döndürür.
  - **Not ekle:** Diğer moderatörler için not bırakır.
  - **Düzenleme geçmişi:** Aynı içeriğe ait bütün kayıtları notlarla ve güncel metinle birlikte sırayla gösterir.
- **Kelime bazlı fark gösterimi:** Düzenlemelerde silinen kısımlar kırmızı, eklenen kısımlar yeşil gösterilir. Yan yana görünüme de geçilebilir.
- **Şüpheli içerik işaretleme:** Kayıt yazılırken hesaplanır.
  - telefon numaraları (boşlukla bölünmüş ya da yazıyla yazılmış olanlar dahil)
  - e-posta adresleri (`ad (at) site (dot) com` gibi gizlenmiş yazımlar dahil)
  - sosyal medya ve mesajlaşma uygulamaları (WhatsApp, Telegram, Instagram, Discord…) ve `@kullanıcıadı`
  - bağlantılar ve alan adları
  - kendi yasaklı kelime listen

  Türkçe ve İngilizce kalıplar ayrı ayrı açılıp kapatılabilir. `ig`, `dc` gibi kısa kısaltmalar yalnızca iletişim bağlamında işaretlenir.
- **Filtreler:** yazan, profil sahibi, inceleyen moderatör, tarih aralığı, durum, mesaj/yorum, sadece şüpheliler.
- **Moderatör işlem geçmişi (ayrı izinle):** Kim neyi onayladı, uyardı, geri getirdi ya da not etti. Moderatöre ve işlem türüne göre filtrelenebilir.
- **Otomatik temizlik:** Ayarlanabilir saklama süresinden sonra küçük partilerle yapılır.
- **IP kaydı isteğe bağlı:** Mevcut IP adresleri de temizlenebilir.

## Büyük forumlar için tasarım

- Üye silme ya da düzenleme yaptığında eklenti tek bir hafif satır yazar (düzenlemede buna ek olarak tek satırlık bir sayaç). Entity katmanı kullanılmaz, sayfa gösterimlerinde ek okuma yapılmaz.
- XenForo'nun çekirdek tablolarına sütun eklenmez. Veriler eklentinin üç tablosunda tutulur: `xf_fdjs_ppm_log`, `xf_fdjs_ppm_edit_count` ve `xf_fdjs_ppm_action`.
- Listeler **keyset sayfalama** kullanır (`OFFSET` yok), bu yüzden tablo büyüdükçe yavaşlamaz.
- Her filtrenin arkasında bir indeks var. Sorgudan önce kullanıcı adları ID'ye, tarih aralıkları ID aralığına çevrilir.
- Menüdeki bekleyen sayısı oturumda bir dakika önbellekte tutulur.
- Temizlik ve IP silme, 500 satırlık partilerle çalışan bir arka plan işinde yapılır; tablo kilitleri kısa kalır.

## Kurulum

1. `upload/` klasörünün içeriğini XenForo'nun kök dizinine yükle. Dosyalar `src/addons/fdjs/ProfilePostsModeration/` altına gider.
2. *Admin CP → Eklentiler* sayfasından **Profile Posts Moderation** eklentisini kur.
3. Türkçe forumlarda aşağıdaki adımla Türkçe çeviriyi içe aktar.

### Türkçe çeviri

Eklentinin ana metinleri İngilizce. Türkçe göstermek için:

1. *Görünüm → Diller → İçe aktar* sayfasına git.
2. `translations/fdjs-ProfilePostsModeration-tr-TR.xml` dosyasını seç.
3. **Dilin üzerine yaz** seçeneğini işaretle ve mevcut Türkçe dilini seç.

Yalnızca bu eklentinin metinleri değişir, Türkçe dil paketinin geri kalanına dokunulmaz. Türkçe dilinin dil kodu `tr-TR` olmalı.

### Yükseltme

Yeni dosyaları eskilerinin üzerine yükle ve *Eklentiler* sayfasında *Yükselt*'e bas. Bütün veriler korunur.

**Türkçe bir forumda 1.x'ten 2.0.0'a yükseltirken:** Ana metinler artık İngilizce. Yükseltmeden sonra Türkçe çeviri dosyasını içe aktar, yoksa eklentinin sayfaları İngilizce görünür.

## Ayarlar

**İzinler**

| İzin | Bölüm | Kurulumdan sonraki varsayılan |
|---|---|---|
| Profil mesajları denetim sayfasını kullan | Profil mesajı moderatör izinleri | Profil mesajlarını kalıcı silebilen gruplar ve moderatörler |
| Profil mesajı denetiminde moderatör işlem geçmişini görüntüle | Profil mesajı moderatör izinleri | Yöneticiler grubu |
| Profil mesajı / yorum düzenleme hakkı | Profil mesajı izinleri | Kendi profil mesajını düzenleyebilen gruplara `1` |

Düzenleme hakkı: `-1` (Sınırsız) = sınır yok, `0` = düzenleyemez, `n` = her mesaj ya da yorum için n kez. Birden fazla grubu olan üyede en yüksek değer geçerlidir.

**Seçenekler** (*Kurulum → Seçenekler → Profil Mesajları Denetimi*)

- Kayıt saklama süresi, gün olarak (varsayılan 90, `0` = hiç silme)
- IP adresi saklama ve mevcut IP adreslerini temizleme
- Şüpheli içerik tespiti: telefon, e-posta, sosyal medya, bağlantı, yasaklı kelimeler
- Türkçe kalıpları kullan / İngilizce kalıpları kullan

## Uyumluluk

Denetim sayfasının bağlantısı, `PAGE_CONTAINER` şablonundaki `<!--[XF:mod_tools_menu:bottom]-->` işaretini arayan bir şablon değişikliğiyle XenForo'nun *Moderatör araçları* menüsüne eklenir. Bir tema bu işareti kaldırmışsa bağlantı görünmez, ama sayfa `/pp-moderation/` adresinden çalışmaya devam eder.

## Kaldırma

Kaldırma işlemi eklentinin üç tablosunu ve izin kayıtlarını siler.

## Testler

`tests/detector_test.php`, şüpheli içerik tespitini Türkçe ve İngilizce örnek metinlerle dener. XenForo gerektirmez:

```
php tests/detector_test.php
```

## Lisans

[MIT Lisansı](LICENSE) ile yayımlanmıştır. Telif bilgisi korunduğu sürece ticari projeler dahil serbestçe kullanılabilir, değiştirilebilir ve dağıtılabilir.
