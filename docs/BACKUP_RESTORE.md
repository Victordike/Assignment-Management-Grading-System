# Backup & Recovery Procedure (SRS Section 18.6)

Always back up **both** the MySQL database and the protected `uploads/` directory together so `uploaded_files` metadata stays synchronized with physical files on disk.

## 1. Backup
### Database (`mysqldump`)
```bash
mysqldump -u <db_user> -p --single-transaction --routines --triggers amgs_fpog > amgs_backup_$(date +%Y%m%d_%H%M).sql
```
*(In XAMPP on Windows, run `C:\xampp\mysql\bin\mysqldump.exe` with the same flags.)*

### Uploaded Files
```bash
tar -czf amgs_uploads_$(date +%Y%m%d_%H%M).tar.gz uploads/
```

Store encrypted backup copies off-server and verify integrity periodically.

## 2. Restore
1. Put the site in maintenance mode (or stop Apache briefly).
2. Restore database:
   ```bash
   mysql -u <db_user> -p amgs_fpog < amgs_backup_YYYYMMDD_HHMM.sql
   ```
3. Restore uploads directory (preserving permissions so Apache can read/write):
   ```bash
   tar -xzf amgs_uploads_YYYYMMDD_HHMM.tar.gz -C /path/to/assignment-management-system/
   ```
4. Verify:
   - Log in as Administrator and check **Audit Logs**.
   - Test downloading an assignment attachment via `download.php`.
   - Confirm server clock and `system_settings.display_timezone` (`Africa/Lagos`) are accurate.
