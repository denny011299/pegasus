# DB handoff PP (ganti laptop)

File: `pp_laptop_handoff_pegasuso_sprint3.sql`  
Sumber: DB lokal `pegasuso_sprint3` (worktree branch `fase2/feat-production-planning`)

## Import di laptop baru

```bash
# Laragon / MySQL lokal
mysql -uroot -e "CREATE DATABASE IF NOT EXISTS pegasuso_sprint3 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -uroot pegasuso_sprint3 < database/sql/pp_laptop_handoff_pegasuso_sprint3.sql
```

PowerShell:

```powershell
& "C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe" -uroot -e "CREATE DATABASE IF NOT EXISTS pegasuso_sprint3 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
Get-Content database\sql\pp_laptop_handoff_pegasuso_sprint3.sql -Raw | & "C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe" -uroot pegasuso_sprint3
```

Lalu di `.env` worktree PP:

```
DB_DATABASE=pegasuso_sprint3
DB_USERNAME=root
DB_PASSWORD=
```

```bash
php artisan optimize:clear
```
