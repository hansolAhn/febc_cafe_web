# FEBC Cafe Handoff - 2026-05-25

이 문서는 새 채팅에서 바로 이어서 개발하기 위한 현재 상태 요약입니다.

## 프로젝트 위치

```text
D:\development\cafe.febc.net
```

실제 PHP 앱:

```text
public_html
```

기존 Next.js 카페 프로젝트는 `febc_cafe` 폴더에 참고용으로 남아 있습니다.

## 로컬 실행

```powershell
C:\php\php-7.4.33\php.exe -S localhost:8030 -t public_html
```

주소:

```text
키오스크 주문화면: http://localhost:8030
직원 주문현황: http://localhost:8030/cafe.html
관리자: http://localhost:8030/admin.html
```

## 현재 운영 구조 결정

갤럭시탭에 ACR122U를 직접 연결하지 않습니다.

테스트 결과:

```text
ACR122U -> PC 직접 연결: 정상, 불 들어옴
ACR122U -> 갤럭시탭 + 코드웨이 USB-C 허브: 불 안 들어옴
유선 마우스 -> 갤럭시탭 + 코드웨이 USB-C 허브: 정상
```

따라서 허브/패드 OTG는 살아 있지만 ACR122U는 패드 직결용으로 적합하지 않다고 판단했습니다.

운영 구조:

```text
ACR122U 리더기
-> 기존 카페 PC에 USB 연결
-> 카페 PC에서 NFC 브릿지 프로그램 실행
-> 브릿지가 카드 UID를 카페 서버 API로 전송
-> 갤럭시탭 주문웹은 서버에서 새 UID를 받아옴
-> UID가 등록되어 있으면 직원/포인트 표시
-> UID가 미등록이면 사원증 등록 모달 표시
-> 주문 완료 시 카페 PC 직원화면에 주문 표시
```

역할:

```text
갤럭시탭: 손님용 주문 화면
기존 카페 PC: ACR122U 연결 + NFC 브릿지 실행 + 직원 주문현황 화면
카페 서버/PHP API: UID 전달, 직원 조회, 포인트 차감, 주문 저장
```

## 포커스 문제

카페 PC에서 직원 주문확인 화면에 포커스가 있어도 문제 없게 만듭니다.

이유:

```text
브릿지는 키보드 입력을 받는 방식이 아닙니다.
ACR122U 장치를 직접 읽어서 서버로 UID를 전송합니다.
```

피해야 할 방식:

```text
리더기를 키보드처럼 써서 현재 포커스된 창에 UID 입력
```

사용할 방식:

```text
브릿지 프로그램이 ACR122U를 직접 읽고 서버로 UID 전송
```

## 사원증 등록 정책

사원증 태그로 들어오는 값은 직원 정보가 아니라 카드 UID입니다.  
따라서 UID와 직원을 연결하는 등록 과정은 필요합니다.

다만 카페에서는 처음 한 번만 짧게 자동 등록합니다.

흐름:

```text
등록된 사원증 태그
-> 직원/포인트 조회
-> 메뉴 선택

미등록 사원증 태그
-> 등록 모달 표시
-> 이름 + 휴대폰번호 전체 입력
-> 직원 DB와 일치하면 UID 자동 등록
-> 바로 직원/포인트 조회
-> 메뉴 선택

사원증 없음
-> 시작 화면 우측 검색 아이콘
-> 이름 + 휴대폰번호 전체 입력
-> NO_CARD 주문
-> UID 등록은 하지 않음
```

자동 등록 안전 조건:

```text
이름 정확히 일치
휴대폰번호 전체 일치
UID가 다른 직원에게 이미 등록되어 있지 않음
등록 로그 저장
관리자에서 자동 등록 카드 확인/비활성화 가능
```

## 현재 만든 카페용 NFC 브릿지

렌탈웹 브릿지를 덮어쓰지 않고 카페용으로 새로 만들었습니다.

원본:

```text
tools\nfc_bridge_cafe.py
```

설정 예시:

```text
tools\nfc_bridge_cafe_config.example.json
```

빌드 결과:

```text
dist\nfc_bridge_cafe.exe
dist\nfc_bridge_cafe_console.exe
dist\nfc_bridge_cafe_config.json
```

현재 설정:

```json
{
  "tagPushUrl": "http://localhost:8030/api/cafe/bridge/tag-push.php",
  "kioskId": "main",
  "apiTimeout": 5
}
```

운영 서버에서는 exe 옆의 `nfc_bridge_cafe_config.json`을 아래처럼 바꾸면 됩니다.

```json
{
  "tagPushUrl": "https://cafe.febc.net/api/cafe/bridge/tag-push.php",
  "kioskId": "main",
  "apiTimeout": 5
}
```

브릿지가 전송하는 payload:

```json
{
  "kioskId": "main",
  "cardUid": "04A1B2C3D4",
  "source": "CAFE_PC_BRIDGE",
  "bridgeVersion": "2026.05.25-cafe1"
}
```

브릿지 동작:

```text
ACR122U에서 UID 읽기
중복 태그 1.5초 이내 무시
POST tagPushUrl
성공하면 짧게 beep
실패하면 error beep
```

## 현재 PHP 앱 주요 파일

```text
public_html/index.html
public_html/cafe.html
public_html/admin.html
public_html/assets/css/app.css
public_html/assets/js/api.js
public_html/assets/js/card-reader.js
public_html/assets/js/kiosk.js
public_html/assets/js/cafe-board.js
public_html/assets/js/admin.js
public_html/common/var.php
public_html/common/common.php
public_html/api/cafe/bootstrap.php
public_html/api/cafe/lib/kiosk.php
public_html/api/cafe/lib/order.php
public_html/api/cafe/lib/settings.php
public_html/api/cafe/kiosk/menus.php
public_html/api/cafe/kiosk/tag.php
public_html/api/cafe/kiosk/no-card.php
public_html/api/cafe/kiosk/order.php
public_html/api/cafe/kiosk/settings.php
public_html/api/cafe/admin/kiosk-settings.php
public_html/api/cafe/admin/kiosk-hero-upload.php
public_html/api/cafe/orders/list.php
public_html/api/cafe/orders/status.php
public_html/api/cafe/orders/cancel.php
public_html/sql/schema.sql
```

## 이미 구현된 주요 기능

```text
키오스크 첫 화면: 사원증 태그 대기 화면
우측 작은 검색 아이콘: 사원증 없는 경우 이름/전화번호 검색
NO_CARD 주문 흐름
개인 포인트/부서 포인트 walletType, walletId 전송 준비
메뉴 선택 화면 하단 주문확인 패널
주문 전체보기 시 하단 패널이 위로 확장
결제 화면에서도 포인트 지갑 변경 가능
관리자 화면에서 키오스크 첫 화면 사진 업로드 가능
관리자 화면에서 하단 사원증 안내 바 테마 변경 가능
```

## 아직 DB/API 미완성 또는 다음 작업

아직 브릿지가 호출할 PHP API와 갤럭시탭 폴링은 미구현입니다.

다음 작업 순서:

```text
1. public_html/sql/schema.sql에 cafe_kiosk_tag_events 테이블 추가
2. public_html/api/cafe/bridge/tag-push.php 생성
3. public_html/api/cafe/bridge/tag-poll.php 생성
4. public_html/api/cafe/kiosk/link-card.php 생성
5. public_html/assets/js/api.js에 pollBridgeTag(), linkCardToEmployee() 추가
6. public_html/index.html에 미등록 사원증 등록 모달 추가
7. public_html/assets/js/kiosk.js에 첫 화면 폴링 추가
8. 등록된 UID면 기존 lookupEmployeeByCard(cardUid) 흐름 실행
9. 미등록 UID면 이름/전화번호 등록 모달 열기
10. 등록 성공 시 UID를 직원에게 연결하고 메뉴 선택 화면으로 이동
```

## 추가할 DB 테이블 예시

```text
cafe_kiosk_tag_events
- id
- kiosk_id
- card_uid
- source
- status: NEW / CONSUMED / EXPIRED
- created_at
- consumed_at
- expires_at
```

태그 이벤트 정책:

```text
tag-push.php: 브릿지가 보낸 UID를 NEW 상태로 저장
tag-poll.php: kioskId 기준 최신 NEW 이벤트를 반환하고 CONSUMED 처리
만료 시간: 약 15초 권장
짧은 시간 같은 UID 중복 태그는 하나만 처리
```

## DB 접속 주의

현재 `public_html/common/var.php`는 DB placeholder일 수 있습니다.

```php
$cafe_mysql_host = '127.0.0.1';
$cafe_mysql_port = '3306';
$cafe_mysql_user = 'cafe';
$cafe_mysql_pwd = 'CHANGE_ME';
$cafe_mysql_db = 'cafefebcnet';
```

실제 DB가 생성되면 이 값을 수정하고 `public_html/sql/schema.sql`을 적용해야 합니다.

## 검증 기록

카페용 브릿지:

```text
Python syntax compile 통과
PyInstaller 빌드 성공
dist\nfc_bridge_cafe.exe 생성
dist\nfc_bridge_cafe_console.exe 생성
```

PHP/JS 앱:

```text
이전 단계에서 주요 JS node --check 통과
신규 bridge PHP API는 아직 만들지 않았으므로 다음 채팅에서 구현 필요
```
