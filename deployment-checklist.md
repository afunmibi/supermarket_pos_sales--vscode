# Supermarket POS System - Deployment Checklist

## Pre-Deployment Setup

### 1. Environment Requirements
- [ ] PHP 7.4 or higher
- [ ] MySQL 5.7 or higher
- [ ] Apache/Nginx with mod_rewrite enabled
- [ ] GD Library enabled (for barcode generation)
- [ ] mysqli extension enabled
- [ ] json extension enabled
- [ ] mbstring extension enabled

### 2. Server Configuration

#### Apache (.htaccess)
- [ ] Ensure mod_rewrite is enabled
- [ ] Verify .htaccess is working (AllowOverride All)
- [ ] Set proper file permissions (755 for directories, 644 for files)

#### Nginx Configuration
```nginx
server {
    listen 80;
    server_name pos.example.com;
    root /var/www/supermarket_pos;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?url=$uri&$args;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php7.4-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.ht {
        deny all;
    }
}
```

### 3. Database Setup
- [ ] Create MySQL database: `CREATE DATABASE supermarket_pos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
- [ ] Import schema: `mysql -u root -p supermarket_pos_opencode < database/schema.sql` (includes all tables + seed data)
- [ ] Verify default admin user exists (admin/admin123)
- [ ] Test database connection

### 4. Application Configuration
- [ ] Copy `.env.example` to `.env` (if using env-based config)
- [ ] Update database credentials in config/database.php
- [ ] Set appropriate APP_URL
- [ ] Configure session timeout settings
- [ ] Set tax rate (default: 7.5% for Nigeria)
- [ ] Configure default printer settings

### 5. Security Hardening
- [ ] Change default admin password immediately
- [ ] Enable SSL certificate (Let's Encrypt)
- [ ] Disable directory listing in web root
- [ ] Set restrictive file permissions
- [ ] Configure firewall (allow only ports 80, 443)
- [ ] Enable PHP security settings:
  ```ini
  expose_php = Off
  disable_functions = exec,shell_exec,system,passthru,popen
  open_basedir = /var/www/supermarket_pos:/tmp
  ```
- [ ] Set session cookie flags: httponly, secure, samesite

### 6. Dependencies Installation
```bash
# Install Composer dependencies
composer install --no-dev --optimize-autoloader

# Create upload directories
mkdir -p uploads/barcodes
mkdir -p uploads/backups
chmod 755 uploads/barcodes uploads/backups
```

### 7. Cron Jobs Setup
```cron
# Process receipt print queue every minute
* * * * * php /var/www/supermarket_pos/api/index.php receipt/queue/process

# Database backup at midnight
0 0 * * * php /var/www/supermarket_pos/api/admin/backup/create

# Clean old logs (retention: 30 days)
0 2 * * * php /var/www/supermarket_pos/cron/cleanup_logs.php
```

### 8. Monitoring Setup
- [ ] Configure error logging to file (not display)
- [ ] Set up health check endpoint
- [ ] Monitor database connection pool
- [ ] Track disk space for backups
- [ ] Monitor receipt print queue

## Post-Deployment Verification

### 1. Functional Testing
- [ ] Login with all three roles (admin, manager, staff)
- [ ] Test barcode scanning flow
- [ ] Complete a test sale transaction
- [ ] Verify receipt generation
- [ ] Check inventory deduction
- [ ] Test product search
- [ ] Verify dashboard displays correct data
- [ ] Test report generation

### 2. Performance Testing
- [ ] Barcode scan response < 200ms
- [ ] Transaction completion < 2 seconds
- [ ] Dashboard load < 3 seconds
- [ ] Report generation < 30 seconds
- [ ] Real-time updates < 5 seconds

### 3. Security Testing
- [ ] Verify CSRF protection on all POST endpoints
- [ ] Test permission boundaries (staff can't access admin)
- [ ] Verify SQL injection protection
- [ ] Check XSS protection on all output
- [ ] Test session timeout redirects
- [ ] Verify password hashing (bcrypt)

### 4. Backup Verification
- [ ] Manual backup creation works
- [ ] Backup files are created in correct directory
- [ ] Database restore from backup works
- [ ] Auto-backup cron job is functional

## Production Go-Live

### Final Checks
- [ ] All configuration values set correctly
- [ ] Debug mode disabled (APP_DEBUG = false)
- [ ] Error reporting set to log only
- [ ] SSL certificate valid and configured
- [ ] Backup system operational
- [ ] Monitoring alerts configured
- [ ] Staff accounts created with proper roles
- [ ] Product catalog imported
- [ ] Printer configured and tested
- [ ] Barcode scanner configured

### Rollback Plan
- [ ] Database backup available
- [ ] Previous code version tagged in git
- [ ] Quick revert procedure documented

## Performance Optimization Tips

1. **Database Optimization**
   - Add indexes on frequently queried columns (already included in schema)
   - Use EXPLAIN to analyze slow queries
   - Consider enabling MySQL query cache

2. **Caching Strategy**
   - Cache product list (1 hour TTL)
   - Cache user permissions (session-based)
   - Cache system configuration
   - Use Redis if available for session storage

3. **Frontend Optimization**
   - Minify CSS/JS assets
   - Enable gzip compression
   - Lazy load images
   - Use CDN for third-party libraries

4. **API Optimization**
   - Paginate all list endpoints
   - Use JSON compression for large payloads
   - Implement rate limiting on login endpoints
