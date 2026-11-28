# 기존 데이터베이스 마이그레이션

새 데이터베이스는 [설치 가이드](SETUP_GUIDE.md)에 따라 `init.sql`로 초기화합니다. 아래 절차는 기존 콘텐츠를 계속 사용하는 설치에 해당합니다.

1. phpMyAdmin의 **내보내기**로 DB를 백업하고 `uploads/`도 별도로 복사합니다. SQL 백업을 운영 DB와 다른 테스트 DB에 복원합니다.
2. 테스트 DB에서 테이블 목록과 구조를 확인합니다. 현재 API가 요구하는 테이블과 언어별 컬럼은 [init.sql](init.sql)에 정의되어 있습니다.
3. `migration_multilang.sql`과 `migration_safe.sql`은 과거 한국어·영어 스키마를 대상으로 합니다. 일부 기존 컬럼을 삭제하며 중국어를 포함한 현재 스키마는 완성하지 않습니다. 백업에서 확인한 테이블 구조에 맞춰 필요한 변화만 테스트 DB에 적용합니다.
4. 언어별 데이터가 보존됐는지 확인하고 `section_images.section_key`의 중복을 점검합니다. 같은 키에 여러 행이 있으면 백업과 대조해 보존할 데이터를 결정한 뒤 고유 키를 추가합니다.
5. 테스트 사이트에 연결해 세 언어의 홈페이지와 관리자 저장·업로드를 확인합니다. 확인한 마이그레이션을 운영 DB에 적용하기 전에 운영 백업을 다시 확인합니다.

```sql
SHOW TABLES;
SHOW COLUMNS FROM hero_slides;
SHOW COLUMNS FROM section_images;
SELECT section_key, COUNT(*) AS rows_per_key
FROM section_images
GROUP BY section_key
HAVING COUNT(*) > 1;
```

PHP에서 사용할 DB 계정과 비밀번호는 [설치 가이드](SETUP_GUIDE.md)에 명시된 환경 변수로 전달합니다. 이전 저장소에 커밋된 비밀번호를 사용 중이면 운영 전환 전에 교체합니다.
