<?php
/** Court filing, official order, evidence disclosure and attorney engagement workflows. */

if (!function_exists('ensureCourtDocketSchema')) {
    function ensureCourtDocketSchema(PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS court_dockets (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            docket_no VARCHAR(40) NULL UNIQUE,
            category VARCHAR(32) NOT NULL DEFAULT 'civil',
            court_level VARCHAR(16) NOT NULL DEFAULT 'federal',
            filing_authority VARCHAR(16) NOT NULL DEFAULT 'court',
            title VARCHAR(220) NOT NULL,
            plaintiff_id INT NOT NULL,
            plaintiff_name VARCHAR(160) NOT NULL,
            filed_by_id INT NULL,
            represented_person_name VARCHAR(160) NULL,
            represented_person_email VARCHAR(254) NULL,
            representation_basis TEXT NULL,
            defendant_name VARCHAR(200) NOT NULL,
            defendant_id INT NULL,
            defendant_email VARCHAR(254) NULL,
            facts MEDIUMTEXT NOT NULL,
            legal_basis TEXT NOT NULL,
            requested_relief TEXT NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'submitted',
            assigned_judge_id INT NULL,
            assigned_agency VARCHAR(80) NULL,
            assigned_user_id INT NULL,
            hearing_at DATETIME NULL,
            hearing_place VARCHAR(220) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_court_docket_status (status,created_at),
            KEY idx_court_docket_plaintiff (plaintiff_id,created_at),
            KEY idx_court_docket_agency (assigned_agency,status),
            KEY idx_court_docket_user (assigned_user_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        foreach (['filed_by_id'=>'INT NULL','represented_person_name'=>'VARCHAR(160) NULL','represented_person_email'=>'VARCHAR(254) NULL','representation_basis'=>'TEXT NULL'] as $column=>$definition) {
            if (!$pdo->query('SHOW COLUMNS FROM court_dockets LIKE '.$pdo->quote($column))->fetch()) $pdo->exec("ALTER TABLE court_dockets ADD COLUMN `$column` $definition");
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS court_docket_evidence (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            docket_id INT UNSIGNED NOT NULL,
            submitted_by INT NOT NULL,
            title VARCHAR(220) NOT NULL,
            display_text VARCHAR(180) NOT NULL,
            evidence_url TEXT NOT NULL,
            description TEXT NULL,
            plaintiff_visible TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_court_evidence_docket (docket_id,id),
            KEY idx_court_evidence_submitter (submitted_by)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS court_orders (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            order_no VARCHAR(48) NULL UNIQUE,
            docket_id INT UNSIGNED NOT NULL,
            order_type VARCHAR(40) NOT NULL,
            court_level VARCHAR(16) NOT NULL DEFAULT 'federal',
            title VARCHAR(240) NOT NULL,
            motivation MEDIUMTEXT NOT NULL,
            resolution MEDIUMTEXT NOT NULL,
            terms TEXT NULL,
            target_agency VARCHAR(80) NULL,
            assigned_user_id INT NULL,
            due_at DATETIME NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'active',
            issuer_id INT NOT NULL,
            issuer_name VARCHAR(160) NOT NULL,
            issuer_signature_path VARCHAR(255) NULL,
            issuer_signed_at DATETIME NULL,
            seal_url TEXT NULL,
            snapshot_hash CHAR(64) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_court_orders_docket (docket_id,created_at),
            KEY idx_court_orders_issuer (issuer_id,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS court_docket_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            docket_id INT UNSIGNED NOT NULL,
            order_id INT UNSIGNED NULL,
            actor_id INT NOT NULL,
            event_type VARCHAR(48) NOT NULL,
            details TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_court_docket_events (docket_id,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS court_evidence_requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            docket_id INT UNSIGNED NOT NULL,
            requester_id INT NOT NULL,
            request_order_id INT UNSIGNED NULL,
            requested_evidence_ids TEXT NOT NULL,
            requested_evidence_text TEXT NULL,
            recipient_scope VARCHAR(16) NOT NULL DEFAULT 'court',
            motion_type VARCHAR(32) NOT NULL DEFAULT 'evidence',
            motivation TEXT NOT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'pending',
            decision_order_id INT UNSIGNED NULL,
            decided_by INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            decided_at DATETIME NULL,
            KEY idx_court_evidence_requests (docket_id,status,created_at),
            KEY idx_court_evidence_requester (requester_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS court_evidence_disclosures (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            docket_id INT UNSIGNED NOT NULL,
            evidence_id INT UNSIGNED NOT NULL,
            recipient_id INT NOT NULL,
            order_id INT UNSIGNED NOT NULL,
            authorized_by INT NOT NULL,
            expires_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_court_disclosure (evidence_id,recipient_id,order_id),
            KEY idx_court_disclosure_recipient (recipient_id,docket_id,expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS court_attorney_contracts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            docket_id INT UNSIGNED NOT NULL,
            attorney_id INT NOT NULL,
            citizen_id INT NOT NULL,
            contract_no VARCHAR(48) NULL UNIQUE,
            scope MEDIUMTEXT NOT NULL,
            fee_terms VARCHAR(500) NOT NULL DEFAULT '',
            additional_terms MEDIUMTEXT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'awaiting_citizen',
            document_hash CHAR(64) NOT NULL,
            attorney_name VARCHAR(160) NOT NULL,
            attorney_signature_path VARCHAR(255) NULL,
            attorney_signed_at DATETIME NOT NULL,
            citizen_name VARCHAR(160) NULL,
            citizen_signature_path VARCHAR(255) NULL,
            citizen_signed_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_court_contract_case (docket_id,status),
            KEY idx_court_contract_parties (attorney_id,citizen_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Keep portal correspondence available even if mail.php has not been opened yet.
        $pdo->exec("CREATE TABLE IF NOT EXISTS mail_messages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            sender_id INT NOT NULL,
            subject VARCHAR(200) NOT NULL,
            body TEXT NOT NULL,
            sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            parent_id INT UNSIGNED NULL,
            thread_id INT UNSIGNED NULL,
            INDEX idx_mail_sender (sender_id), INDEX idx_mail_sent (sent_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS mail_recipients (
            message_id INT UNSIGNED NOT NULL,
            user_id INT NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            folder VARCHAR(16) NOT NULL DEFAULT 'inbox',
            recipient_type VARCHAR(8) NOT NULL DEFAULT 'to',
            delivered_at DATETIME NULL,
            read_at DATETIME NULL,
            PRIMARY KEY (message_id,user_id), INDEX idx_mail_recipient (user_id,is_read)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS mail_sender_state (
            message_id INT UNSIGNED NOT NULL,
            user_id INT NOT NULL,
            folder VARCHAR(16) NOT NULL DEFAULT 'sent',
            is_important TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (message_id,user_id), INDEX idx_mail_sender_folder (user_id,folder,is_important)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if(!$pdo->query("SHOW COLUMNS FROM court_docket_evidence LIKE 'plaintiff_visible'")->fetch())$pdo->exec('ALTER TABLE court_docket_evidence ADD COLUMN plaintiff_visible TINYINT(1) NOT NULL DEFAULT 1');
        foreach(['court_level'=>"VARCHAR(16) NOT NULL DEFAULT 'federal'",'filing_authority'=>"VARCHAR(16) NOT NULL DEFAULT 'court'",'defendant_id'=>'INT NULL','defendant_email'=>'VARCHAR(254) NULL','source_docket_id'=>'INT UNSIGNED NULL','source_order_id'=>'INT UNSIGNED NULL'] as $column=>$definition){if(!$pdo->query("SHOW COLUMNS FROM court_dockets LIKE ".$pdo->quote($column))->fetch())$pdo->exec("ALTER TABLE court_dockets ADD COLUMN `$column` $definition");}
        if(!$pdo->query("SHOW COLUMNS FROM court_orders LIKE 'court_level'")->fetch())$pdo->exec("ALTER TABLE court_orders ADD COLUMN court_level VARCHAR(16) NOT NULL DEFAULT 'federal'");
        if(!$pdo->query("SHOW COLUMNS FROM court_evidence_requests LIKE 'request_order_id'")->fetch())$pdo->exec('ALTER TABLE court_evidence_requests ADD COLUMN request_order_id INT UNSIGNED NULL');
        foreach(['requested_evidence_text'=>'TEXT NULL',"recipient_scope"=>"VARCHAR(16) NOT NULL DEFAULT 'court'",'motion_type'=>"VARCHAR(32) NOT NULL DEFAULT 'evidence'",'court_level'=>"VARCHAR(16) NOT NULL DEFAULT 'federal'"] as $column=>$definition){if(!$pdo->query('SHOW COLUMNS FROM court_evidence_requests LIKE '.$pdo->quote($column))->fetch())$pdo->exec("ALTER TABLE court_evidence_requests ADD COLUMN `$column` $definition");}
        foreach (['mail_messages'=>['parent_id'=>'INT UNSIGNED NULL','thread_id'=>'INT UNSIGNED NULL'],'mail_recipients'=>['folder'=>"VARCHAR(16) NOT NULL DEFAULT 'inbox'",'recipient_type'=>"VARCHAR(8) NOT NULL DEFAULT 'to'",'delivered_at'=>'DATETIME NULL','read_at'=>'DATETIME NULL'] ] as $table=>$columns) {
            foreach ($columns as $column=>$definition) {
                $exists=$pdo->query("SHOW COLUMNS FROM `$table` LIKE ".$pdo->quote($column))->fetch();
                if(!$exists)$pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
            }
        }
    }
}

if (!function_exists('court_log_event')) {
    function court_log_event(PDO $pdo, int $docketId, int $actorId, string $type, string $details = '', ?int $orderId = null): void {
        $pdo->prepare('INSERT INTO court_docket_events (docket_id,order_id,actor_id,event_type,details) VALUES (?,?,?,?,?)')
            ->execute([$docketId,$orderId,$actorId,$type,$details]);
    }
}

if (!function_exists('court_official_seal')) {
    function court_official_seal(string $agency = 'court'): string {
        return (string)(agency_meta($agency)['seal'] ?? agency_meta('government')['seal'] ?? '');
    }
}

if (!function_exists('court_create_order')) {
    function court_create_order(PDO $pdo, int $docketId, int $issuerId, string $type, string $title, string $motivation, string $resolution, string $terms = '', ?string $agency = null, ?int $assignedUserId = null, ?string $dueAt = null, string $status = 'active', string $issuerAgency = 'court'): array {
        $issuerStmt=$pdo->prepare('SELECT username,signature FROM users WHERE id=?');
        $issuerStmt->execute([$issuerId]);
        $issuer=$issuerStmt->fetch() ?: ['username'=>'Суд','signature'=>null];
        $seal=court_official_seal($issuerAgency);
        $snapshot=hash('sha256',json_encode([$docketId,$type,$title,$motivation,$resolution,$terms,$agency,$dueAt,$issuer['username'],$seal],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        $pdo->prepare('INSERT INTO court_orders (docket_id,order_type,title,motivation,resolution,terms,target_agency,assigned_user_id,due_at,status,issuer_id,issuer_name,issuer_signature_path,issuer_signed_at,seal_url,snapshot_hash) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),?,?)')
            ->execute([$docketId,$type,mb_substr($title,0,240),$motivation,$resolution,$terms,$agency,$assignedUserId,$dueAt,$status,$issuerId,$issuer['username'],$issuer['signature'],$seal,$snapshot]);
        $orderId=(int)$pdo->lastInsertId();
        $prefix=match($type){'final_ruling'=>'DEC','lawyer_motion','lawyer_evidence_request','evidence_request_decision'=>'MOT','petition_filing'=>'PET','case_complaint'=>'CMP','prosecutor_acceptance','prosecutor_rejection'=>'PRC',default=>'ORD'};
        $orderNo='SA-'.$prefix.'-'.date('y').'-'.str_pad((string)$orderId,6,'0',STR_PAD_LEFT);
        $pdo->prepare('UPDATE court_orders SET order_no=? WHERE id=?')->execute([$orderNo,$orderId]);
        $levelStmt=$pdo->prepare('SELECT court_level FROM court_dockets WHERE id=?');$levelStmt->execute([$docketId]);$courtLevel=(string)($levelStmt->fetchColumn()?:'federal');
        $pdo->prepare('UPDATE court_orders SET court_level=? WHERE id=?')->execute([$courtLevel,$orderId]);
        court_log_event($pdo,$docketId,$issuerId,'official_order_created',$orderNo.' · '.$title,$orderId);
        // Once a petition is linked to a criminal case, keep its official docket
        // and the working case file in sync without creating a second document.
        if ($type !== 'case_record_mirror' && function_exists('recordCriminalCaseDocument')) {
            try {
                $caseStmt=$pdo->prepare('SELECT id FROM criminal_cases WHERE court_docket_id=? LIMIT 1');$caseStmt->execute([$docketId]);$linkedCaseId=(int)($caseStmt->fetchColumn()?:0);
                if ($linkedCaseId>0) recordCriminalCaseDocument($pdo,$linkedCaseId,'petition_document',$title,"Постанова позову № {$orderNo}.\n\n{$motivation}\n\nРЕЗОЛЮТИВНА ЧАСТИНА\n{$resolution}".($terms!==''?"\n\nСТРОКИ ТА УМОВИ\n{$terms}":''),$issuerId,'Пов’язаний позов','court_order',$orderId);
            } catch (Throwable $e) { error_log('Criminal case document mirror failed: '.$e->getMessage()); }
        }
        return ['id'=>$orderId,'order_no'=>$orderNo,'issuer'=>$issuer,'seal'=>$seal,'hash'=>$snapshot];
    }
}

if (!function_exists('court_send_portal_mail')) {
    function court_send_portal_mail(PDO $pdo, int $senderId, int $recipientId, string $subject, string $body, int $docketId): void {
        try {
            if ($docketId > 0 && !preg_match('~(?:court_docket|case_view)\.php\?~i', $body)) {
                $body = rtrim($body) . "\n\nПов’язана справа: court_docket.php?id=" . $docketId;
            }
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO mail_messages (sender_id,subject,body) VALUES (?,?,?)')->execute([$senderId,mb_substr($subject,0,200),$body]);
            $messageId=(int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE mail_messages SET thread_id=? WHERE id=?')->execute([$messageId,$messageId]);
            $pdo->prepare("INSERT INTO mail_recipients (message_id,user_id,folder,recipient_type,delivered_at) VALUES (?,?,'inbox','to',NOW())")->execute([$messageId,$recipientId]);
            $pdo->prepare("INSERT INTO mail_sender_state (message_id,user_id,folder) VALUES (?,?,'sent')")->execute([$messageId,$senderId]);
            $pdo->commit();
            // Mail has its own unread counter and inbox. Avoid creating a second
            // bell notification for the same delivered message.
        } catch (Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            error_log('Court portal mail delivery failed for docket '.$docketId.': '.$e->getMessage());
            notify($pdo,$recipientId,'case_judge',$subject,$body,'court_docket.php?id='.$docketId);
        }
    }
}

if (!function_exists('court_active_attorney')) {
    function court_active_attorney(PDO $pdo, int $userId): ?array {
        require_once __DIR__ . '/attorney_permissions.php';
        syncAttorneyLicenseRole($pdo, $userId);
        try {
            $st=$pdo->prepare("SELECT id,full_name,license_no,sector,status FROM attorney_registry WHERE user_id=? AND status='active' AND (approval_until IS NULL OR approval_until>=CURDATE()) ORDER BY id DESC LIMIT 1");
            $st->execute([$userId]);
            return $st->fetch() ?: null;
        } catch (PDOException $e) { return null; }
    }
}

if (!function_exists('court_active_contract')) {
    function court_active_contract(PDO $pdo, int $docketId, int $attorneyId, int $citizenId): ?array {
        $st=$pdo->prepare("SELECT * FROM court_attorney_contracts WHERE docket_id=? AND attorney_id=? AND citizen_id=? AND status='signed' ORDER BY id DESC LIMIT 1");
        $st->execute([$docketId,$attorneyId,$citizenId]);
        return $st->fetch() ?: null;
    }
}

if (!function_exists('court_can_view_docket')) {
    function court_can_view_docket(PDO $pdo, array $docket, int $userId): bool {
        // The petition and public court docket are public records; restricted material is
        // filtered separately by court_can_view_order() and court_evidence_visible().
        return true;
    }
}

if (!function_exists('court_can_view_order')) {
    function court_can_view_order(PDO $pdo, array $docket, array $order, int $userId): bool {
        if (($order['order_type'] ?? '') === 'case_record_mirror') {
            $caseStmt=$pdo->prepare('SELECT id,classification,author_id FROM criminal_cases WHERE court_docket_id=? LIMIT 1');$caseStmt->execute([(int)$docket['id']]);$linkedCase=$caseStmt->fetch(PDO::FETCH_ASSOC);
            if ($linkedCase && ($linkedCase['classification'] ?? 'public') !== 'public') {
                $privileged=isGovernor()||isCourtJudge()||canPostDecree($pdo,'prosecutor')||(canViewCases()&&!userIsFormerCaseCreator($pdo,$linkedCase,$userId))||userIsCurrentCaseCustodian($pdo,$linkedCase,$userId);
                if (!$privileged) return false;
            }
        }
        if(in_array((string)($order['order_type']??''),['petition_filing','judge_acceptance','judge_rejection','prosecutor_acceptance','prosecutor_rejection','hearing_notice','final_ruling','defendant_response','case_complaint','case_record_mirror'],true))return true;
        if($userId>0&&((int)($docket['filed_by_id']??0)===$userId||(int)($order['issuer_id']??0)===$userId))return true;
        if(isGovernor()||isCourtJudge()||canPostDecree($pdo,'prosecutor'))return true;
        $staff=(!empty($docket['assigned_agency']) && agency_slug_for_user($pdo,$userId)===$docket['assigned_agency']) || (int)($docket['assigned_user_id']??0)===$userId;
        if($staff)return true;
        $party=(int)$docket['plaintiff_id']===$userId || (int)($docket['defendant_id']??0)===$userId || (bool)(court_active_attorney($pdo,$userId) && court_active_contract($pdo,(int)$docket['id'],$userId,(int)$docket['plaintiff_id']));
        if(!$party)return false;
        if((int)($docket['defendant_id']??0)===$userId&&$order['order_type']==='attorney_contract')return false;
        if(in_array($order['order_type'],['petition_filing','judge_acceptance','judge_rejection','prosecutor_acceptance','prosecutor_rejection','hearing_notice','final_ruling','attorney_contract','defendant_response'],true))return true;
        if(in_array($order['order_type'],['lawyer_evidence_request','lawyer_motion','evidence_request_decision'],true)){$st=$pdo->prepare('SELECT 1 FROM court_evidence_requests WHERE docket_id=? AND requester_id=? AND (request_order_id=? OR decision_order_id=?) LIMIT 1');$st->execute([(int)$docket['id'],$userId,(int)$order['id'],(int)$order['id']]);if($st->fetchColumn())return true;}
        $st=$pdo->prepare('SELECT 1 FROM court_evidence_disclosures WHERE order_id=? AND recipient_id=? LIMIT 1');
        $st->execute([(int)$order['id'],$userId]);
        return (bool)$st->fetchColumn();
    }
}

if (!function_exists('court_evidence_visible')) {
    function court_evidence_visible(PDO $pdo, array $docket, int $evidenceId, int $userId): bool {
        $public=$pdo->prepare('SELECT plaintiff_visible FROM court_docket_evidence WHERE id=? AND docket_id=?');$public->execute([$evidenceId,(int)$docket['id']]);if((bool)$public->fetchColumn())return true;
        if(isGovernor()||isCourtJudge()||canPostDecree($pdo,'prosecutor'))return true;
        if((int)$docket['plaintiff_id']===$userId){$ev=$pdo->prepare('SELECT plaintiff_visible FROM court_docket_evidence WHERE id=? AND docket_id=?');$ev->execute([$evidenceId,(int)$docket['id']]);return (bool)$ev->fetchColumn();}
        if((int)($docket['defendant_id']??0)===$userId){$ev=$pdo->prepare('SELECT plaintiff_visible FROM court_docket_evidence WHERE id=? AND docket_id=?');$ev->execute([$evidenceId,(int)$docket['id']]);if((bool)$ev->fetchColumn())return true;}
        $agency=agency_slug_for_user($pdo,$userId);
        if((!empty($docket['assigned_agency'])&&$agency===$docket['assigned_agency'])||(int)($docket['assigned_user_id']??0)===$userId)return true;
        if(court_active_attorney($pdo,$userId)&&court_active_contract($pdo,(int)$docket['id'],$userId,(int)$docket['plaintiff_id'])){
            $public=$pdo->prepare('SELECT plaintiff_visible FROM court_docket_evidence WHERE id=? AND docket_id=?');$public->execute([$evidenceId,(int)$docket['id']]);
            if((bool)$public->fetchColumn())return true;
        }
        $st=$pdo->prepare('SELECT 1 FROM court_evidence_disclosures WHERE docket_id=? AND evidence_id=? AND recipient_id=? AND (expires_at IS NULL OR expires_at>NOW()) LIMIT 1');
        $st->execute([(int)$docket['id'],$evidenceId,$userId]);
        return (bool)$st->fetchColumn();
    }
}

if (!function_exists('court_valid_evidence_url')) {
    function court_valid_evidence_url(string $url): bool {
        $url=trim($url);
        if($url===''||strlen($url)>2000||preg_match('/[\x00-\x20\\\\]/',$url)||!filter_var($url,FILTER_VALIDATE_URL))return false;
        $parts=parse_url($url);
        if(!is_array($parts)||strtolower((string)($parts['scheme']??''))!=='https'||isset($parts['user'])||isset($parts['pass']))return false;
        if(isset($parts['port'])&&(int)$parts['port']!==443)return false;
        $host=strtolower(rtrim((string)($parts['host']??''),'.'));
        if($host===''||filter_var($host,FILTER_VALIDATE_IP))return false;

        $trusted=['imgur.com','i.imgur.com','youtube.com','youtu.be','youtube-nocookie.com','government.gt.tc'];
        $configured=(string)getenv('PORTAL_VERIFIED_EVIDENCE_HOSTS');
        foreach(explode(',',$configured) as $verifiedHost){$verifiedHost=strtolower(trim($verifiedHost));if($verifiedHost!==''&&preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/',$verifiedHost))$trusted[]=$verifiedHost;}
        $hostAllowed=false;
        foreach(array_unique($trusted) as $trustedHost){if($host===$trustedHost||str_ends_with($host,'.'.$trustedHost)){$hostAllowed=true;break;}}
        if(!$hostAllowed)return false;

        // Do not accept links that explicitly request a download or point to
        // common attachment/archive/executable formats. Remote Content-Disposition
        // cannot be inspected safely from the portal, so external links require
        // an explicit user confirmation before opening (see evidence_link.php).
        parse_str((string)($parts['query']??''),$query);
        foreach($query as $key=>$value){
            if(preg_match('/download|attachment|force[_-]?dl/i',(string)$key))return false;
            if(is_string($value)&&in_array(strtolower($value),['download','attachment'],true))return false;
        }
        if(preg_match('/\.(?:pdf|docx?|xlsx?|pptx?|zip|rar|7z|tar|gz|exe|msi|dmg|apk|csv)(?:$|\/)/i',(string)($parts['path']??'')))return false;
        return true;
    }
}

if (!function_exists('court_format_time')) {
    function court_format_time(?string $value, string $format='d.m.Y H:i'): string {
        if(!$value)return '';
        try { return (new DateTimeImmutable($value,new DateTimeZone(date_default_timezone_get())))->setTimezone(new DateTimeZone('Europe/Kyiv'))->format($format); }
        catch(Throwable $e) { return ''; }
    }
}

if (!function_exists('court_render_access_page')) {
    function court_render_access_page(string $title, string $message, int $status=403, string $backUrl='court_docket.php', string $backLabel='До судового діловодства'): never {
        http_response_code($status);
        $pageTitle=$title;$active='court_docket';$extraHead='<link rel="stylesheet" href="court-docket.css?v=20261206-21">';
        require __DIR__.'/header.php';
        $safeTitle=htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $safeMessage=htmlspecialchars($message,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $safeUrl=htmlspecialchars($backUrl,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $safeLabel=htmlspecialchars($backLabel,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        echo '<main class="cd-access-page"><section class="cd-access-card"><div class="cd-access-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 4 6v5c0 5 3.4 8 8 10 4.6-2 8-5 8-10V6l-8-3Z"/><path d="M12 8v5M12 16h.01"/></svg></div><span class="cd-kicker">ОФІЦІЙНИЙ ПОРТАЛ · HTTP '.$status.'</span><h1>'.$safeTitle.'</h1><p>'.$safeMessage.'</p><a class="cd-btn primary" href="'.$safeUrl.'">'.$safeLabel.'</a></section></main>';
        require __DIR__.'/footer.php';
        exit;
    }
}
