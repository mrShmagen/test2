# Пивляндия iOS 3.0 — alpha

Нативный SwiftUI, iOS 17+, без WKWebView. Сборка GitHub Actions на macOS; XcodeGen создаёт Xcode-проект из project.yml. 
Используется тот же JSON API, что Android 3.0, на основе актуального сайта 08.12.2026. Сайт в main не меняется. Серверные cabinet.php и native_v3_payload.php должны быть установлены в тестовую среду перед интеграционной проверкой. URL в API.swift по умолчанию указывает на app.pivland.ru/new4; перед тестом личных данных замените на тестовый HTTPS-хост и соответствующие проверки URL. Обычная авторизация сайта допускает вход без пароля; до клиентского релиза нужно усилить подтверждение личности. Не распространять alpha клиентам.

## Сборка
- GitHub Actions: Build Pivland iOS, ветка ios-native.
- Артефакт симулятора Pivland.app и отдельный неподписанный device .app. Они не устанавливаются на обычный iPhone без подписи.
- Локально на macOS: brew install xcodegen; cd ios; ./prepare-icon.sh; xcodegen generate; open Pivland.xcodeproj.
- Для реального iPhone нужна подпись Apple Development/Distribution и provisioning profile. Для TestFlight/App Store — аккаунт Apple Developer, App Store Connect и проверка правил Apple. Секреты и сертификаты в Git не коммитить.
- Проверка на физическом iPhone, интеграционные тесты, push/APNs, Apple Wallet, постоянный кеш и восстановление незавершённого запроса рулетки после закрытия процесса ещё не готовы. Сессия хранится только в памяти; биометрия защищает уже открытый кабинет и не заменяет серверную авторизацию. Карта QR требует сети. Карта магазинов отображает только координаты, возвращённые API; требуется проверить фактические поля.
