<?php
ob_start();
error_reporting(0);
ini_set('display_errors', 0);
mysqli_report(MYSQLI_REPORT_OFF);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    ob_end_clean();
    http_response_code(200);
    exit();
}

function sendJson($data, $statusCode = 200) {
    ob_end_clean();
    http_response_code($statusCode);
    echo json_encode($data);
    exit();
}

// Restituisce coordinate GPS realistiche in base al nome del campo o della città
function inferCoordinates($venueName) {
    $v = strtolower($venueName);
    if (strpos($v, 'san siro') !== false || strpos($v, 'piccolomini') !== false) return [45.478100, 9.123900];
    if (strpos($v, 'moscova') !== false || strpos($v, 'playmore') !== false) return [45.477300, 9.189500];
    if (strpos($v, 'bicocca') !== false || strpos($v, 'milano') !== false) return [45.514500, 9.211000];
    if (strpos($v, 'zalgiris') !== false || strpos($v, 'žalgiris') !== false || strpos($v, 'mindaugo') !== false) return [54.890200, 23.914500];
    if (strpos($v, 'santaka') !== false || strpos($v, 'old town') !== false) return [54.896900, 23.886000];
    if (strpos($v, 'azuolynas') !== false || strpos($v, 'oak') !== false) return [54.899500, 23.949000];
    // Default: KTU Sports Center, Kaunas
    return [54.902700, 23.957500];
}

try {
    $conn = @new mysqli("localhost", "root", "");
    if ($conn->connect_error) {
        sendJson(["success" => false, "error" => "MySQL connection failed. Make sure MySQL is started in XAMPP!"], 500);
    }

    $conn->query("CREATE DATABASE IF NOT EXISTS sportmatch_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $conn->select_db("sportmatch_db");

    // 1. Verifica schema principale
    $checkCol = $conn->query("SHOW COLUMNS FROM SPORT LIKE 'Sport_Format'");
    if (!$checkCol || $checkCol->num_rows === 0) {
        $conn->query("SET FOREIGN_KEY_CHECKS = 0");
        $conn->query("DROP TABLE IF EXISTS JOIN_REQUEST");
        $conn->query("DROP TABLE IF EXISTS `MATCH`");
        $conn->query("DROP TABLE IF EXISTS VENUE");
        $conn->query("DROP TABLE IF EXISTS SPORT");
        $conn->query("DROP TABLE IF EXISTS USERS");
        $conn->query("SET FOREIGN_KEY_CHECKS = 1");

        $conn->query("CREATE TABLE USERS (
            ID_User INT AUTO_INCREMENT PRIMARY KEY,
            Name VARCHAR(100) NOT NULL,
            Surname VARCHAR(100) NOT NULL,
            Email VARCHAR(150) NOT NULL UNIQUE,
            PasswordHash VARCHAR(255) NOT NULL,
            Username VARCHAR(100) NOT NULL UNIQUE,
            Bio VARCHAR(255) DEFAULT 'Sport enthusiast ready for the next match!',
            City VARCHAR(100) DEFAULT 'Kaunas',
            Phone VARCHAR(50) DEFAULT '+370 600 00000',
            Karma_Score INT DEFAULT 100,
            Ability_Level VARCHAR(50) DEFAULT 'Intermediate',
            Favorite_Sports VARCHAR(255) DEFAULT 'Football,Padel,Basketball',
            Push_Notifications BOOLEAN DEFAULT TRUE,
            Match_Reminders BOOLEAN DEFAULT TRUE,
            Dark_Mode BOOLEAN DEFAULT FALSE,
            Is_Player BOOLEAN DEFAULT TRUE,
            Is_Organizer BOOLEAN DEFAULT TRUE
        )");

        $conn->query("CREATE TABLE SPORT (
            ID_Sport INT AUTO_INCREMENT PRIMARY KEY,
            Sport_Name VARCHAR(100) NOT NULL,
            Sport_Category VARCHAR(50) NOT NULL,
            Sport_Format VARCHAR(50) NOT NULL,
            Default_Players INT NOT NULL
        )");

        $conn->query("CREATE TABLE VENUE (
            ID_Venue INT AUTO_INCREMENT PRIMARY KEY,
            Venue_Name VARCHAR(150) NOT NULL,
            Address VARCHAR(255),
            Latitude DECIMAL(10, 8),
            Longitude DECIMAL(11, 8)
        )");

        $conn->query("CREATE TABLE `MATCH` (
            ID_Match INT AUTO_INCREMENT PRIMARY KEY,
            Title VARCHAR(200) NOT NULL,
            Date DATE NOT NULL,
            Start_Time TIME NOT NULL,
            End_Time TIME,
            Total_Slots INT NOT NULL,
            Remaining_Slots INT NOT NULL,
            Fee_Per_Person DECIMAL(6, 2) DEFAULT 0.00,
            Match_Status ENUM('OPEN', 'FULL', 'CANCELLED', 'COMPLETED') DEFAULT 'OPEN',
            ID_Organizer INT NOT NULL,
            ID_Sport INT NOT NULL,
            ID_Venue INT NOT NULL,
            FOREIGN KEY (ID_Organizer) REFERENCES USERS(ID_User) ON DELETE CASCADE,
            FOREIGN KEY (ID_Sport) REFERENCES SPORT(ID_Sport) ON DELETE CASCADE,
            FOREIGN KEY (ID_Venue) REFERENCES VENUE(ID_Venue) ON DELETE CASCADE
        )");

        $conn->query("CREATE TABLE JOIN_REQUEST (
            ID_Request INT AUTO_INCREMENT PRIMARY KEY,
            Request_Date DATETIME DEFAULT CURRENT_TIMESTAMP,
            Request_Status ENUM('PENDING', 'ACCEPTED', 'REJECTED', 'CANCELLED') DEFAULT 'ACCEPTED',
            ID_Player INT NOT NULL,
            ID_Match INT NOT NULL,
            FOREIGN KEY (ID_Player) REFERENCES USERS(ID_User) ON DELETE CASCADE,
            FOREIGN KEY (ID_Match) REFERENCES `MATCH`(ID_Match) ON DELETE CASCADE
        )");

        $defaultHash = password_hash('password123', PASSWORD_DEFAULT);

        $conn->query("INSERT INTO USERS (Name, Surname, Email, PasswordHash, Username, Bio, City, Phone, Karma_Score, Ability_Level, Favorite_Sports, Is_Player, Is_Organizer) VALUES
            ('Fabio', 'Mariani', 'fabio@email.com', '$defaultHash', 'fabio_m', 'Erasmus student & football lover. Always looking for competitive 5v5 games!', 'Kaunas', '+39 333 1234567', 98, 'Advanced', 'Football,Padel,Basketball', TRUE, TRUE),
            ('Luca', 'Bianchi', 'luca@email.com', '$defaultHash', 'lucab', 'Midfielder and Padel player. Available on evenings.', 'Milano', '+39 340 9876543', 95, 'Intermediate', 'Football,Padel', TRUE, FALSE),
            ('Andrea', 'Rossi', 'andrea@email.com', '$defaultHash', 'andrear', 'Point guard & indoor volleyball spiker.', 'Kaunas', '+370 611 22334', 92, 'Advanced', 'Basketball,Volleyball', TRUE, FALSE)
        ");

        $conn->query("INSERT INTO SPORT (Sport_Name, Sport_Category, Sport_Format, Default_Players) VALUES
            ('Football 5v5 (Futsal)', 'Football', '5v5 (Futsal)', 10),
            ('Football 7v7', 'Football', '7v7', 14),
            ('Football 8v8', 'Football', '8v8', 16),
            ('Football 11v11', 'Football', '11v11 (Full Pitch)', 22),
            ('Basketball 1v1', 'Basketball', '1v1 (Half Court)', 2),
            ('Basketball 3v3', 'Basketball', '3v3 (Streetball)', 6),
            ('Basketball 5v5', 'Basketball', '5v5 (Full Court)', 10),
            ('Padel 1v1', 'Padel', '1v1 (Singles)', 2),
            ('Padel 2v2', 'Padel', '2v2 (Doubles)', 4),
            ('Tennis 1v1', 'Tennis', '1v1 (Singles)', 2),
            ('Tennis 2v2', 'Tennis', '2v2 (Doubles)', 4),
            ('Volleyball 6v6', 'Volleyball', '6v6 (Indoor)', 12),
            ('Beach Volley 2v2', 'Volleyball', '2v2 (Beach)', 4),
            ('Beach Volley 4v4', 'Volleyball', '4v4 (Beach)', 8),
            ('Badminton 1v1', 'Badminton', '1v1 (Singles)', 2),
            ('Badminton 2v2', 'Badminton', '2v2 (Doubles)', 4),
            ('Table Tennis 1v1', 'Table Tennis', '1v1 (Singles)', 2),
            ('Table Tennis 2v2', 'Table Tennis', '2v2 (Doubles)', 4),
            ('Rugby 7s', 'Rugby', '7v7 (Sevens)', 14),
            ('Touch Rugby 5v5', 'Rugby', '5v5 (Touch)', 10)
        ");

        $conn->query("INSERT INTO VENUE (Venue_Name, Address, Latitude, Longitude) VALUES
            ('Centro Sportivo San Siro', 'Via Piccolomini 2, Milano', 45.478100, 9.123900),
            ('KTU Sports Center', 'Radvilėnų pl. 19, Kaunas', 54.902700, 23.957500),
            ('PlayMore Moscova', 'Via della Moscova 26, Milano', 45.477300, 9.189500),
            ('Žalgiris Arena Court', 'Karaliaus Mindaugo pr. 50, Kaunas', 54.890200, 23.914500)
        ");

        $conn->query("INSERT INTO `MATCH` (Title, Date, Start_Time, End_Time, Total_Slots, Remaining_Slots, Fee_Per_Person, ID_Organizer, ID_Sport, ID_Venue) VALUES
            ('Competitive 5v5 Evening Match', '2026-11-18', '20:00:00', '21:30:00', 10, 2, 7.50, 1, 1, 1),
            ('Midweek 7v7 Friendly Game', '2026-11-19', '19:00:00', '20:30:00', 14, 3, 8.00, 1, 2, 3),
            ('Intermediate Padel Doubles', '2026-11-20', '18:00:00', '19:30:00', 4, 1, 12.00, 2, 9, 2),
            ('Streetball 3v3 Pickup Game', '2026-11-21', '17:30:00', '19:00:00', 6, 2, 0.00, 3, 6, 2),
            ('Indoor Volleyball Mixed 6v6', '2026-11-22', '21:00:00', '22:30:00', 12, 4, 5.00, 3, 12, 4),
            ('Sunday Morning Tennis Singles', '2026-11-23', '10:00:00', '11:30:00', 2, 1, 10.00, 2, 10, 2)
        ");

        $conn->query("INSERT INTO JOIN_REQUEST (ID_Player, ID_Match, Request_Status) VALUES
            (2, 1, 'ACCEPTED'),
            (3, 1, 'ACCEPTED'),
            (3, 2, 'ACCEPTED'),
            (1, 3, 'ACCEPTED'),
            (2, 4, 'ACCEPTED')
        ");
    }

    // 2. Migrazioni automatiche colonne
    $conn->query("ALTER TABLE USERS ADD COLUMN Bio VARCHAR(255) DEFAULT 'Sport enthusiast ready for the next match!'");
    $conn->query("ALTER TABLE USERS ADD COLUMN City VARCHAR(100) DEFAULT 'Kaunas'");
    $conn->query("ALTER TABLE USERS ADD COLUMN Phone VARCHAR(50) DEFAULT '+370 600 00000'");
    $conn->query("ALTER TABLE USERS ADD COLUMN Favorite_Sports VARCHAR(255) DEFAULT 'Football,Padel,Basketball'");
    $conn->query("ALTER TABLE USERS ADD COLUMN Push_Notifications BOOLEAN DEFAULT TRUE");
    $conn->query("ALTER TABLE USERS ADD COLUMN Match_Reminders BOOLEAN DEFAULT TRUE");
    $conn->query("ALTER TABLE USERS ADD COLUMN Dark_Mode BOOLEAN DEFAULT FALSE");
    $conn->query("ALTER TABLE `MATCH` ADD COLUMN Title VARCHAR(200) DEFAULT 'Sport Match'");

    // Aggiorna eventuali Venue senza coordinate
    $conn->query("UPDATE VENUE SET Latitude = 54.902700, Longitude = 23.957500 WHERE Latitude IS NULL");

    // 3. Tabelle Club (con Invite_Code, Is_Private e Invited_IDs per gestire inviti e codici!)
    $checkClubTable = $conn->query("SHOW TABLES LIKE 'CLUBS'");
    if (!$checkClubTable || $checkClubTable->num_rows === 0) {
        $conn->query("CREATE TABLE IF NOT EXISTS CLUBS (
            ID_Club INT AUTO_INCREMENT PRIMARY KEY,
            Club_Name VARCHAR(100) NOT NULL UNIQUE,
            Description VARCHAR(255) DEFAULT 'Amateur sports group for regular matches',
            Sport_Category VARCHAR(50) DEFAULT 'Football',
            Invite_Code VARCHAR(30) DEFAULT 'CLUB-2026',
            Is_Private BOOLEAN DEFAULT FALSE,
            ID_Creator INT DEFAULT 1,
            Member_IDs VARCHAR(255) DEFAULT '1,2,3',
            Invited_IDs VARCHAR(255) DEFAULT ''
        )");

        $conn->query("INSERT IGNORE INTO CLUBS (Club_Name, Description, Sport_Category, Invite_Code, Is_Private, ID_Creator, Member_IDs, Invited_IDs) VALUES
            ('Kaunas Erasmus Football Clan', 'Weekly 5v5 and 7v7 matches at KTU Center', 'Football', 'KTU-5V5', FALSE, 1, '1,2,3', ''),
            ('Milano Padel Friends', 'Doubles padel matches around San Siro & Moscova', 'Padel', 'PADEL-MI', FALSE, 2, '1,2', '3'),
            ('KTU Streetball Crew', '3v3 pickup basketball every weekend', 'Basketball', 'BASKET-3V3', FALSE, 3, '2,3', '1'),
            ('Zalgiris VIP Volleyball', 'Private indoor 6v6 club (Invite or Code required)', 'Volleyball', 'VOLLEY-VIP', TRUE, 3, '3', '1')
        ");
    } else {
        $conn->query("ALTER TABLE CLUBS ADD COLUMN Invite_Code VARCHAR(30) DEFAULT 'SPORT-100'");
        $conn->query("ALTER TABLE CLUBS ADD COLUMN Is_Private BOOLEAN DEFAULT FALSE");
        $conn->query("ALTER TABLE CLUBS ADD COLUMN Invited_IDs VARCHAR(255) DEFAULT ''");
        $conn->query("UPDATE CLUBS SET Invite_Code = CONCAT('CLUB-', ID_Club, '00') WHERE Invite_Code = 'SPORT-100' OR Invite_Code IS NULL");
    }

    $checkClubItems = $conn->query("SHOW TABLES LIKE 'CLUB_ITEMS'");
    if (!$checkClubItems || $checkClubItems->num_rows === 0) {
        $conn->query("CREATE TABLE IF NOT EXISTS CLUB_ITEMS (
            ID_Item INT AUTO_INCREMENT PRIMARY KEY,
            Club_Name VARCHAR(100) NOT NULL,
            ID_Sender INT NOT NULL,
            Sender_Name VARCHAR(100) NOT NULL,
            Item_Type ENUM('MESSAGE', 'POLL') DEFAULT 'MESSAGE',
            Message_Text VARCHAR(500) NOT NULL,
            Sport_Category VARCHAR(50) DEFAULT 'Football',
            Sport_Format VARCHAR(50) DEFAULT '5v5 (Futsal)',
            Venue_Name VARCHAR(150) DEFAULT 'KTU Sports Center',
            Match_Date VARCHAR(30) DEFAULT '24/11/2026',
            Match_Time VARCHAR(20) DEFAULT '20:00',
            Total_Slots INT DEFAULT 10,
            Accepted_Users VARCHAR(255) DEFAULT '1,2',
            Declined_Users VARCHAR(255) DEFAULT '',
            Is_Converted_To_Public BOOLEAN DEFAULT FALSE,
            Created_At VARCHAR(20) DEFAULT '19:30'
        )");

        $conn->query("CREATE TABLE IF NOT EXISTS MATCH_MESSAGES (
            ID_Msg INT AUTO_INCREMENT PRIMARY KEY,
            ID_Match INT NOT NULL,
            ID_Sender INT NOT NULL,
            Sender_Name VARCHAR(100) NOT NULL,
            Message_Text VARCHAR(500) NOT NULL,
            Created_At VARCHAR(20) DEFAULT '19:45'
        )");

        $conn->query("INSERT INTO CLUB_ITEMS (Club_Name, ID_Sender, Sender_Name, Item_Type, Message_Text, Created_At) VALUES
            ('Kaunas Erasmus Football Clan', 2, 'Luca Bianchi', 'MESSAGE', 'Hey guys! Are we playing our usual 5v5 match this Thursday evening?', '18:40'),
            ('Kaunas Erasmus Football Clan', 3, 'Andrea Rossi', 'MESSAGE', 'I am available! Let us launch a quick poll to see how many we are.', '18:42')
        ");

        $conn->query("INSERT INTO CLUB_ITEMS (Club_Name, ID_Sender, Sender_Name, Item_Type, Message_Text, Sport_Category, Sport_Format, Venue_Name, Match_Date, Match_Time, Total_Slots, Accepted_Users, Declined_Users, Is_Converted_To_Public, Created_At) VALUES
            ('Kaunas Erasmus Football Clan', 1, 'Fabio Mariani', 'POLL', 'Thursday Night Clan 5v5', 'Football', '5v5 (Futsal)', 'KTU Sports Center', '26/11/2026', '20:30', 10, '1,2,3', '', FALSE, '18:45'),
            ('Milano Padel Friends', 2, 'Luca Bianchi', 'MESSAGE', 'Who is up for a doubles match at San Siro this weekend?', '19:10'),
            ('Milano Padel Friends', 2, 'Luca Bianchi', 'POLL', 'Weekend Padel Doubles', 'Padel', '2v2 (Doubles)', 'Centro Sportivo San Siro', '28/11/2026', '18:00', 4, '2,1', '3', FALSE, '19:15')
        ");

        $conn->query("INSERT INTO MATCH_MESSAGES (ID_Match, ID_Sender, Sender_Name, Message_Text, Created_At) VALUES
            (1, 1, 'Fabio Mariani', 'Welcome to the roster! Please bring both a dark and a white shirt.', '19:00'),
            (1, 2, 'Luca Bianchi', 'Got it! I will be there 10 minutes before kickoff.', '19:05')
        ");
    }

    function formatUserRow($user, $conn) {
        $userId = intval($user['ID_User']);
        $orgRes = $conn->query("SELECT COUNT(*) AS cnt FROM `MATCH` WHERE ID_Organizer = $userId");
        $organizedCount = ($orgRes && $r = $orgRes->fetch_assoc()) ? intval($r['cnt']) : 0;

        $playRes = $conn->query("SELECT COUNT(*) AS cnt FROM JOIN_REQUEST WHERE ID_Player = $userId AND Request_Status = 'ACCEPTED'");
        $joinedCount = ($playRes && $r = $playRes->fetch_assoc()) ? intval($r['cnt']) : 0;

        $favString = $user['Favorite_Sports'] ?? 'Football,Padel,Basketball';
        $favList = array_values(array_filter(array_map('trim', explode(',', $favString))));

        return [
            "id_user" => $userId,
            "name" => $user['Name'],
            "surname" => $user['Surname'],
            "email" => $user['Email'],
            "username" => $user['Username'],
            "bio" => $user['Bio'] ?? 'Sport enthusiast ready for the next match!',
            "city" => $user['City'] ?? 'Kaunas',
            "phone" => $user['Phone'] ?? '+39 333 1234567',
            "karma_score" => intval($user['Karma_Score'] ?? 100),
            "ability_level" => $user['Ability_Level'] ?? 'Intermediate',
            "favorite_sports" => $favList,
            "push_notifications" => isset($user['Push_Notifications']) ? (bool)$user['Push_Notifications'] : true,
            "match_reminders" => isset($user['Match_Reminders']) ? (bool)$user['Match_Reminders'] : true,
            "dark_mode" => isset($user['Dark_Mode']) ? (bool)$user['Dark_Mode'] : false,
            "is_player" => (bool)($user['Is_Player'] ?? true),
            "is_organizer" => (bool)($user['Is_Organizer'] ?? true),
            "matches_organized" => $organizedCount,
            "matches_joined" => $joinedCount
        ];
    }

    function attachRosterToMatch($row, $conn) {
        $matchId = intval($row['id_match']);
        $orgId = intval($row['id_organizer']);
        $roster = [[
            "id_user" => $orgId,
            "name" => trim($row['organizer_name'] ?? 'Organizer'),
            "username" => $row['organizer_username'] ?? 'host',
            "role" => "Host",
            "karma" => intval($row['organizer_karma'] ?? 100),
            "level" => $row['organizer_level'] ?? 'Advanced',
            "bio" => $row['organizer_bio'] ?? '',
            "city" => $row['organizer_city'] ?? 'Kaunas',
            "favorite_sports" => $row['organizer_favorites'] ?? ''
        ]];
        $rSql = "
          SELECT u.ID_User, CONCAT(u.Name, ' ', u.Surname) AS player_name,
                 u.Username, u.Karma_Score, u.Ability_Level, u.Bio, u.City, u.Favorite_Sports
          FROM JOIN_REQUEST jr
          JOIN USERS u ON jr.ID_Player = u.ID_User
          WHERE jr.ID_Match = $matchId AND jr.Request_Status = 'ACCEPTED'
          ORDER BY jr.Request_Date ASC
        ";
        $rRes = $conn->query($rSql);
        if ($rRes) {
            while ($p = $rRes->fetch_assoc()) {
                $roster[] = [
                    "id_user" => intval($p['ID_User']),
                    "name" => trim($p['player_name']),
                    "username" => $p['Username'] ?? 'player',
                    "role" => "Player",
                    "karma" => intval($p['Karma_Score'] ?? 95),
                    "level" => $p['Ability_Level'] ?? 'Intermediate',
                    "bio" => $p['Bio'] ?? '',
                    "city" => $p['City'] ?? 'Kaunas',
                    "favorite_sports" => $p['Favorite_Sports'] ?? ''
                ];
            }
        }
        $row['roster'] = $roster;
        return $row;
    }

    $action = $_REQUEST['action'] ?? 'get_matches';

    // 1. LOGIN
    if ($action === 'login') {
        $email = $conn->real_escape_string(trim($_REQUEST['email'] ?? ''));
        $password = $_REQUEST['password'] ?? '';

        $res = $conn->query("SELECT * FROM USERS WHERE Email = '$email' LIMIT 1");
        if (!$res || $res->num_rows === 0) {
            sendJson(["success" => false, "error" => "No account found with this email."], 401);
        }

        $user = $res->fetch_assoc();
        $storedHash = $user['PasswordHash'] ?? '';
        $isValid = password_verify($password, $storedHash) || ($password === $storedHash) || ($storedHash === 'hash_psw');

        if (!$isValid) {
            sendJson(["success" => false, "error" => "Incorrect password. Please try again."], 401);
        }

        $formatted = formatUserRow($user, $conn);
        $formatted['success'] = true;
        $formatted['message'] = "Welcome back, " . $user['Name'] . "!";
        sendJson($formatted);
    }

    // 2. REGISTER
    elseif ($action === 'register') {
        $fullName = trim($_REQUEST['full_name'] ?? '');
        $email = $conn->real_escape_string(trim($_REQUEST['email'] ?? ''));
        $password = $_REQUEST['password'] ?? '';

        if (empty($fullName) || empty($email) || empty($password)) {
            sendJson(["success" => false, "error" => "All fields (Name, Email, Password) are required."], 400);
        }

        $check = $conn->query("SELECT ID_User FROM USERS WHERE Email = '$email' LIMIT 1");
        if ($check && $check->num_rows > 0) {
            sendJson(["success" => false, "error" => "This email is already registered."], 409);
        }

        $parts = explode(' ', $fullName, 2);
        $name = $conn->real_escape_string($parts[0]);
        $surname = $conn->real_escape_string($parts[1] ?? '');
        $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $parts[0]));
        $username = $conn->real_escape_string($baseUsername . '_' . rand(100, 999));
        $passwordHash = $conn->real_escape_string(password_hash($password, PASSWORD_DEFAULT));

        $insertSql = "
          INSERT INTO USERS (Name, Surname, Email, PasswordHash, Username, Bio, City, Ability_Level, Favorite_Sports, Is_Player, Is_Organizer)
          VALUES ('$name', '$surname', '$email', '$passwordHash', '$username', 'New player in town!', 'Kaunas', 'Intermediate', 'Football,Padel,Basketball', TRUE, TRUE)
        ";

        if ($conn->query($insertSql)) {
            $newId = $conn->insert_id;
            $res = $conn->query("SELECT * FROM USERS WHERE ID_User = $newId LIMIT 1");
            $user = $res->fetch_assoc();
            $formatted = formatUserRow($user, $conn);
            $formatted['success'] = true;
            $formatted['message'] = "Account created successfully!";
            sendJson($formatted);
        } else {
            sendJson(["success" => false, "error" => "Registration failed: " . $conn->error], 500);
        }
    }

    // 3. GET SPORTS
    elseif ($action === 'get_sports') {
        $res = $conn->query("SELECT ID_Sport AS id_sport, Sport_Name AS sport_name, Sport_Category AS sport_category, Sport_Format AS sport_format, Default_Players AS default_players FROM SPORT ORDER BY Sport_Category ASC, Default_Players ASC");
        $sports = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $row['id_sport'] = intval($row['id_sport']);
                $row['default_players'] = intval($row['default_players']);
                $sports[] = $row;
            }
        }
        sendJson($sports);
    }

    // 4. GET MATCHES (Include Latitudine e Longitudine del campo per il calcolo distanza in km!)
    elseif ($action === 'get_matches') {
        $query = "
          SELECT 
            m.ID_Match AS id_match, m.ID_Sport AS id_sport, m.ID_Venue AS id_venue, m.ID_Organizer AS id_organizer,
            m.Title AS title, m.Date AS raw_date, DATE_FORMAT(m.Date, '%d/%m/%Y') AS match_date,
            TIME_FORMAT(m.Start_Time, '%H:%i') AS match_time, m.Remaining_Slots AS spots_needed,
            m.Total_Slots AS total_spots, m.Fee_Per_Person AS fee_per_person, m.Match_Status AS match_status,
            s.Sport_Name AS sport_name, s.Sport_Category AS sport_category, s.Sport_Format AS sport_format,
            v.Venue_Name AS venue_name, v.Latitude AS venue_lat, v.Longitude AS venue_lng,
            CONCAT(u.Name, ' ', u.Surname) AS organizer_name,
            u.Username AS organizer_username, u.Karma_Score AS organizer_karma, u.Ability_Level AS organizer_level,
            u.Bio AS organizer_bio, u.City AS organizer_city, u.Favorite_Sports AS organizer_favorites
          FROM `MATCH` m
          LEFT JOIN SPORT s ON m.ID_Sport = s.ID_Sport
          LEFT JOIN VENUE v ON m.ID_Venue = v.ID_Venue
          LEFT JOIN USERS u ON m.ID_Organizer = u.ID_User
          WHERE m.Match_Status = 'OPEN'
          ORDER BY m.Date ASC, m.Start_Time ASC
        ";
        $result = $conn->query($query);
        $matches = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                if (empty($row['venue_lat']) || empty($row['venue_lng'])) {
                    $coords = inferCoordinates($row['venue_name'] ?? '');
                    $row['venue_lat'] = $coords[0];
                    $row['venue_lng'] = $coords[1];
                }
                $matches[] = attachRosterToMatch($row, $conn);
            }
        }
        sendJson($matches);
    }

    // 5. JOIN MATCH
    elseif ($action === 'join_match') {
        $matchId = intval($_REQUEST['id_match'] ?? 0);
        $userId  = intval($_REQUEST['id_user'] ?? 1);

        $alreadyCheck = $conn->query("SELECT ID_Request FROM JOIN_REQUEST WHERE ID_Match = $matchId AND ID_Player = $userId AND Request_Status = 'ACCEPTED'");
        if ($alreadyCheck && $alreadyCheck->num_rows > 0) {
            sendJson(["success" => false, "error" => "You have already joined this match!"]);
        }

        $conn->query("UPDATE `MATCH` SET Remaining_Slots = Remaining_Slots - 1 WHERE ID_Match = $matchId AND Remaining_Slots > 0");
        $conn->query("UPDATE `MATCH` SET Match_Status = 'FULL' WHERE ID_Match = $matchId AND Remaining_Slots <= 0");
        $conn->query("INSERT INTO JOIN_REQUEST (ID_Player, ID_Match, Request_Status) VALUES ($userId, $matchId, 'ACCEPTED')");
        sendJson(["success" => true, "message" => "You have joined the match!"]);
    }

    // 6. CREATE MATCH (Salva anche Latitudine e Longitudine del Venue)
    elseif ($action === 'create_match') {
        $organizerId   = intval($_REQUEST['id_organizer'] ?? 1);
        $sportId       = intval($_REQUEST['id_sport'] ?? 0);
        $sportCategory = $conn->real_escape_string($_REQUEST['sport_category'] ?? 'Football');
        $sportFormat   = $conn->real_escape_string($_REQUEST['sport_format'] ?? '5v5 (Futsal)');
        $title         = $conn->real_escape_string(trim($_REQUEST['title'] ?? ''));
        $venueName     = $conn->real_escape_string(trim($_REQUEST['venue_name'] ?? 'KTU Sports Center'));
        $dateInput     = $_REQUEST['match_date'] ?? date('Y-m-d');
        $timeInput     = $conn->real_escape_string($_REQUEST['match_time'] ?? '20:00');
        $spotsNeeded   = max(1, intval($_REQUEST['spots_needed'] ?? 2));
        $feePerPerson  = floatval($_REQUEST['fee_per_person'] ?? 5.00);

        if (strpos($dateInput, '/') !== false) {
            $parts = explode('/', $dateInput);
            if (count($parts) === 3) $dateInput = "{$parts[2]}-{$parts[1]}-{$parts[0]}";
        }
        $sqlDate = $conn->real_escape_string($dateInput);

        if ($sportId > 0) {
            $sportRes = $conn->query("SELECT ID_Sport, Sport_Name, Default_Players FROM SPORT WHERE ID_Sport = $sportId LIMIT 1");
        } else {
            $sportRes = $conn->query("SELECT ID_Sport, Sport_Name, Default_Players FROM SPORT WHERE Sport_Category = '$sportCategory' AND Sport_Format = '$sportFormat' LIMIT 1");
        }

        if ($sportRes && $sportRes->num_rows > 0) {
            $sportRow = $sportRes->fetch_assoc();
            $sportId = intval($sportRow['ID_Sport']);
            $sportFullName = $sportRow['Sport_Name'];
            $totalSpots = intval($sportRow['Default_Players']);
        } else {
            $sportFullName = "$sportCategory $sportFormat";
            $totalSpots = max($spotsNeeded + 2, 4);
            $conn->query("INSERT INTO SPORT (Sport_Name, Sport_Category, Sport_Format, Default_Players) VALUES ('$sportFullName', '$sportCategory', '$sportFormat', $totalSpots)");
            $sportId = $conn->insert_id;
        }

        if ($spotsNeeded > $totalSpots) $totalSpots = $spotsNeeded;
        if (empty($title)) {
            $title = $conn->real_escape_string("Looking for $spotsNeeded player" . ($spotsNeeded === 1 ? "" : "s") . " for $sportFullName");
        }

        $venueRes = $conn->query("SELECT ID_Venue FROM VENUE WHERE Venue_Name = '$venueName' LIMIT 1");
        if ($venueRes && $venueRes->num_rows > 0) {
            $venueRow = $venueRes->fetch_assoc();
            $venueId = intval($venueRow['ID_Venue']);
        } else {
            $coords = inferCoordinates($venueName);
            $lat = isset($_REQUEST['venue_lat']) ? floatval($_REQUEST['venue_lat']) : $coords[0];
            $lng = isset($_REQUEST['venue_lng']) ? floatval($_REQUEST['venue_lng']) : $coords[1];
            $conn->query("INSERT INTO VENUE (Venue_Name, Address, Latitude, Longitude) VALUES ('$venueName', '$venueName', $lat, $lng)");
            $venueId = $conn->insert_id;
        }

        $conn->query("INSERT INTO `MATCH` (Title, Date, Start_Time, Total_Slots, Remaining_Slots, Fee_Per_Person, Match_Status, ID_Organizer, ID_Sport, ID_Venue)
                      VALUES ('$title', '$sqlDate', '$timeInput', $totalSpots, $spotsNeeded, $feePerPerson, 'OPEN', $organizerId, $sportId, $venueId)");
        sendJson(["success" => true, "id_match" => $conn->insert_id, "message" => "Match published successfully!"]);
    }

    // 7. GET PROFILE
    elseif ($action === 'get_profile') {
        $userId = intval($_REQUEST['id_user'] ?? 1);
        $res = $conn->query("SELECT * FROM USERS WHERE ID_User = $userId LIMIT 1");
        if ($res && $res->num_rows > 0) {
            sendJson(formatUserRow($res->fetch_assoc(), $conn));
        } else {
            sendJson(["error" => "User not found"], 404);
        }
    }

    // 8. UPDATE PROFILE
    elseif ($action === 'update_profile') {
        $userId         = intval($_REQUEST['id_user'] ?? 1);
        $name           = $conn->real_escape_string($_REQUEST['name'] ?? 'Fabio');
        $surname        = $conn->real_escape_string($_REQUEST['surname'] ?? 'Mariani');
        $username       = $conn->real_escape_string($_REQUEST['username'] ?? 'fabio_m');
        $email          = $conn->real_escape_string($_REQUEST['email'] ?? 'fabio@email.com');
        $bio            = $conn->real_escape_string($_REQUEST['bio'] ?? '');
        $city           = $conn->real_escape_string($_REQUEST['city'] ?? '');
        $phone          = $conn->real_escape_string($_REQUEST['phone'] ?? '');
        $abilityLevel   = $conn->real_escape_string($_REQUEST['ability_level'] ?? 'Intermediate');
        $favoriteSports = $conn->real_escape_string($_REQUEST['favorite_sports'] ?? '');
        $isPlayer       = isset($_REQUEST['is_player']) ? intval($_REQUEST['is_player']) : 1;
        $isOrganizer    = isset($_REQUEST['is_organizer']) ? intval($_REQUEST['is_organizer']) : 1;

        $conn->query("UPDATE USERS SET Name='$name', Surname='$surname', Username='$username', Email='$email', Bio='$bio', City='$city', Phone='$phone', Ability_Level='$abilityLevel', Favorite_Sports='$favoriteSports', Is_Player=$isPlayer, Is_Organizer=$isOrganizer WHERE ID_User=$userId");
        sendJson(["success" => true, "message" => "Profile updated successfully!"]);
    }

    // 9. UPDATE SETTINGS
    elseif ($action === 'update_settings') {
        $userId = intval($_REQUEST['id_user'] ?? 1);
        $push   = isset($_REQUEST['push_notifications']) ? intval($_REQUEST['push_notifications']) : 1;
        $remind = isset($_REQUEST['match_reminders']) ? intval($_REQUEST['match_reminders']) : 1;
        $dark   = isset($_REQUEST['dark_mode']) ? intval($_REQUEST['dark_mode']) : 0;

        $conn->query("UPDATE USERS SET Push_Notifications = $push, Match_Reminders = $remind, Dark_Mode = $dark WHERE ID_User = $userId");
        if (!empty($_REQUEST['new_password'])) {
            $newHash = $conn->real_escape_string(password_hash($_REQUEST['new_password'], PASSWORD_DEFAULT));
            $conn->query("UPDATE USERS SET PasswordHash = '$newHash' WHERE ID_User = $userId");
        }
        sendJson(["success" => true, "message" => "Settings saved!"]);
    }

    // 10. GET MY MATCHES
    elseif ($action === 'get_my_matches') {
        $userId = intval($_REQUEST['id_user'] ?? 1);

        $joinedRes = $conn->query("
          SELECT m.ID_Match AS id_match, m.ID_Sport AS id_sport, m.ID_Venue AS id_venue, m.ID_Organizer AS id_organizer,
                 m.Title AS title, m.Date AS raw_date, DATE_FORMAT(m.Date, '%d/%m/%Y') AS match_date,
                 TIME_FORMAT(m.Start_Time, '%H:%i') AS match_time, m.Remaining_Slots AS spots_needed,
                 m.Total_Slots AS total_spots, m.Fee_Per_Person AS fee_per_person, m.Match_Status AS match_status,
                 s.Sport_Name AS sport_name, s.Sport_Category AS sport_category, s.Sport_Format AS sport_format,
                 v.Venue_Name AS venue_name, v.Latitude AS venue_lat, v.Longitude AS venue_lng,
                 CONCAT(u.Name, ' ', u.Surname) AS organizer_name,
                 u.Username AS organizer_username, u.Karma_Score AS organizer_karma, u.Ability_Level AS organizer_level,
                 u.Bio AS organizer_bio, u.City AS organizer_city, u.Favorite_Sports AS organizer_favorites,
                 jr.Request_Status AS request_status
          FROM JOIN_REQUEST jr
          JOIN `MATCH` m ON jr.ID_Match = m.ID_Match
          LEFT JOIN SPORT s ON m.ID_Sport = s.ID_Sport
          LEFT JOIN VENUE v ON m.ID_Venue = v.ID_Venue
          LEFT JOIN USERS u ON m.ID_Organizer = u.ID_User
          WHERE jr.ID_Player = $userId AND jr.Request_Status != 'CANCELLED'
          ORDER BY m.Date ASC, m.Start_Time ASC
        ");
        $joinedMatches = [];
        if ($joinedRes) {
            while ($row = $joinedRes->fetch_assoc()) {
                $joinedMatches[] = attachRosterToMatch($row, $conn);
            }
        }

        $orgRes = $conn->query("
          SELECT m.ID_Match AS id_match, m.ID_Sport AS id_sport, m.ID_Venue AS id_venue, m.ID_Organizer AS id_organizer,
                 m.Title AS title, m.Date AS raw_date, DATE_FORMAT(m.Date, '%d/%m/%Y') AS match_date,
                 TIME_FORMAT(m.Start_Time, '%H:%i') AS match_time, m.Remaining_Slots AS spots_needed,
                 m.Total_Slots AS total_spots, m.Fee_Per_Person AS fee_per_person, m.Match_Status AS match_status,
                 s.Sport_Name AS sport_name, s.Sport_Category AS sport_category, s.Sport_Format AS sport_format,
                 v.Venue_Name AS venue_name, v.Latitude AS venue_lat, v.Longitude AS venue_lng,
                 CONCAT(u.Name, ' ', u.Surname) AS organizer_name,
                 u.Username AS organizer_username, u.Karma_Score AS organizer_karma, u.Ability_Level AS organizer_level,
                 u.Bio AS organizer_bio, u.City AS organizer_city, u.Favorite_Sports AS organizer_favorites
          FROM `MATCH` m
          LEFT JOIN SPORT s ON m.ID_Sport = s.ID_Sport
          LEFT JOIN VENUE v ON m.ID_Venue = v.ID_Venue
          LEFT JOIN USERS u ON m.ID_Organizer = u.ID_User
          WHERE m.ID_Organizer = $userId AND m.Match_Status != 'CANCELLED'
          ORDER BY m.Date ASC, m.Start_Time ASC
        ");
        $organizedMatches = [];
        if ($orgRes) {
            while ($row = $orgRes->fetch_assoc()) {
                $organizedMatches[] = attachRosterToMatch($row, $conn);
            }
        }

        sendJson(["joined" => $joinedMatches, "organized" => $organizedMatches]);
    }

    // 11. LEAVE / DELETE MATCH
    elseif ($action === 'leave_match') {
        $matchId = intval($_REQUEST['id_match'] ?? 0);
        $userId  = intval($_REQUEST['id_user'] ?? 1);
        if ($matchId > 0) {
            $conn->query("DELETE FROM JOIN_REQUEST WHERE ID_Match = $matchId AND ID_Player = $userId");
            $conn->query("UPDATE `MATCH` SET Remaining_Slots = Remaining_Slots + 1, Match_Status = 'OPEN' WHERE ID_Match = $matchId");
        }
        sendJson(["success" => true]);
    }
    elseif ($action === 'delete_match') {
        $matchId = intval($_REQUEST['id_match'] ?? 0);
        if ($matchId > 0) {
            $conn->query("DELETE FROM `MATCH` WHERE ID_Match = $matchId");
        }
        sendJson(["success" => true]);
    }

    // 12. GET CLUB ITEMS
    elseif ($action === 'get_club_feed') {
        $clubName = $conn->real_escape_string($_REQUEST['club_name'] ?? 'Kaunas Erasmus Football Clan');
        $res = $conn->query("SELECT * FROM CLUB_ITEMS WHERE Club_Name = '$clubName' ORDER BY ID_Item ASC");
        $items = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $acc = array_values(array_filter(explode(',', $row['Accepted_Users'] ?? '')));
                $dec = array_values(array_filter(explode(',', $row['Declined_Users'] ?? '')));
                $items[] = [
                    "id_item" => intval($row['ID_Item']),
                    "club_name" => $row['Club_Name'],
                    "id_sender" => intval($row['ID_Sender']),
                    "sender_name" => $row['Sender_Name'],
                    "item_type" => $row['Item_Type'],
                    "message_text" => $row['Message_Text'],
                    "sport_category" => $row['Sport_Category'],
                    "sport_format" => $row['Sport_Format'],
                    "venue_name" => $row['Venue_Name'],
                    "match_date" => $row['Match_Date'],
                    "match_time" => $row['Match_Time'],
                    "total_slots" => intval($row['Total_Slots']),
                    "accepted_users" => $acc,
                    "declined_users" => $dec,
                    "is_converted" => (bool)$row['Is_Converted_To_Public'],
                    "created_at" => substr($row['Created_At'] ?? '19:00', 0, 5)
                ];
            }
        }
        sendJson($items);
    }

    // 13. POST CLUB MESSAGE OR POLL
    elseif ($action === 'post_club_item') {
        $clubName   = $conn->real_escape_string($_REQUEST['club_name'] ?? 'Kaunas Erasmus Football Clan');
        $senderId   = intval($_REQUEST['id_sender'] ?? 1);
        $senderName = $conn->real_escape_string($_REQUEST['sender_name'] ?? 'Fabio Mariani');
        $itemType   = ($_REQUEST['item_type'] ?? 'MESSAGE') === 'POLL' ? 'POLL' : 'MESSAGE';
        $text       = $conn->real_escape_string(trim($_REQUEST['message_text'] ?? ''));
        $nowTime    = date('H:i');

        if ($itemType === 'MESSAGE') {
            $conn->query("INSERT INTO CLUB_ITEMS (Club_Name, ID_Sender, Sender_Name, Item_Type, Message_Text, Created_At) VALUES ('$clubName', $senderId, '$senderName', 'MESSAGE', '$text', '$nowTime')");
        } else {
            $cat   = $conn->real_escape_string($_REQUEST['sport_category'] ?? 'Football');
            $fmt   = $conn->real_escape_string($_REQUEST['sport_format'] ?? '5v5 (Futsal)');
            $venue = $conn->real_escape_string($_REQUEST['venue_name'] ?? 'KTU Sports Center');
            $mDate = $conn->real_escape_string($_REQUEST['match_date'] ?? '27/11/2026');
            $mTime = $conn->real_escape_string($_REQUEST['match_time'] ?? '20:00');
            $slots = intval($_REQUEST['total_slots'] ?? 10);
            if (empty($text)) $text = "$cat $fmt Group Proposal";

            $conn->query("INSERT INTO CLUB_ITEMS (Club_Name, ID_Sender, Sender_Name, Item_Type, Message_Text, Sport_Category, Sport_Format, Venue_Name, Match_Date, Match_Time, Total_Slots, Accepted_Users, Created_At)
                          VALUES ('$clubName', $senderId, '$senderName', 'POLL', '$text', '$cat', '$fmt', '$venue', '$mDate', '$mTime', $slots, '$senderId', '$nowTime')");
        }
        sendJson(["success" => true]);
    }

    // 14. VOTE ON POLL
    elseif ($action === 'vote_poll') {
        $itemId = intval($_REQUEST['id_item'] ?? 0);
        $userId = strval(intval($_REQUEST['id_user'] ?? 1));
        $vote   = $_REQUEST['vote'] ?? 'ACCEPT';

        $res = $conn->query("SELECT Accepted_Users, Declined_Users FROM CLUB_ITEMS WHERE ID_Item = $itemId LIMIT 1");
        if ($res && $row = $res->fetch_assoc()) {
            $acc = array_values(array_filter(explode(',', $row['Accepted_Users'] ?? '')));
            $dec = array_values(array_filter(explode(',', $row['Declined_Users'] ?? '')));
            $acc = array_diff($acc, [$userId]);
            $dec = array_diff($dec, [$userId]);
            if ($vote === 'ACCEPT') $acc[] = $userId; else $dec[] = $userId;

            $accStr = $conn->real_escape_string(implode(',', array_unique($acc)));
            $decStr = $conn->real_escape_string(implode(',', array_unique($dec)));
            $conn->query("UPDATE CLUB_ITEMS SET Accepted_Users = '$accStr', Declined_Users = '$decStr' WHERE ID_Item = $itemId");
        }
        sendJson(["success" => true]);
    }

    // 15. CONVERT POLL TO PUBLIC MATCH
    elseif ($action === 'convert_poll_to_match') {
        $itemId = intval($_REQUEST['id_item'] ?? 0);
        $requestUserId = intval($_REQUEST['id_user'] ?? 0);
        $res = $conn->query("SELECT * FROM CLUB_ITEMS WHERE ID_Item = $itemId LIMIT 1");
        if ($res && $poll = $res->fetch_assoc()) {
            $orgId = intval($poll['ID_Sender']);
            if ($requestUserId > 0 && $requestUserId !== $orgId) {
                sendJson(["success" => false, "error" => "Only the match organizer can open this poll to the public feed."], 403);
            }

            $acc = array_values(array_filter(explode(',', $poll['Accepted_Users'] ?? '')));
            $totalSlots = intval($poll['Total_Slots']);
            $missingSlots = max(1, $totalSlots - count($acc));

            $cat = $conn->real_escape_string($poll['Sport_Category']);
            $fmt = $conn->real_escape_string($poll['Sport_Format']);
            $sportRes = $conn->query("SELECT ID_Sport FROM SPORT WHERE Sport_Category = '$cat' AND Sport_Format = '$fmt' LIMIT 1");
            $sportId = ($sportRes && $sr = $sportRes->fetch_assoc()) ? intval($sr['ID_Sport']) : 1;

            $venueName = $conn->real_escape_string($poll['Venue_Name']);
            $venueRes = $conn->query("SELECT ID_Venue FROM VENUE WHERE Venue_Name = '$venueName' LIMIT 1");
            if ($venueRes && $vr = $venueRes->fetch_assoc()) {
                $venueId = intval($vr['ID_Venue']);
            } else {
                $coords = inferCoordinates($venueName);
                $conn->query("INSERT INTO VENUE (Venue_Name, Address, Latitude, Longitude) VALUES ('$venueName', '$venueName', {$coords[0]}, {$coords[1]})");
                $venueId = $conn->insert_id;
            }

            $dateStr = $poll['Match_Date'];
            if (strpos($dateStr, '/') !== false) {
                $p = explode('/', $dateStr);
                if (count($p) === 3) $dateStr = "{$p[2]}-{$p[1]}-{$p[0]}";
            }
            $sqlDate = $conn->real_escape_string($dateStr);
            $sqlTime = $conn->real_escape_string($poll['Match_Time']);
            $title = $conn->real_escape_string("[From Club] " . $poll['Message_Text']);

            $conn->query("INSERT INTO `MATCH` (Title, Date, Start_Time, Total_Slots, Remaining_Slots, Fee_Per_Person, Match_Status, ID_Organizer, ID_Sport, ID_Venue)
                          VALUES ('$title', '$sqlDate', '$sqlTime', $totalSlots, $missingSlots, 6.00, 'OPEN', $orgId, $sportId, $venueId)");
            $newMatchId = $conn->insert_id;

            foreach ($acc as $uid) {
                $uidInt = intval($uid);
                if ($uidInt > 0 && $uidInt !== $orgId) {
                    $conn->query("INSERT INTO JOIN_REQUEST (ID_Player, ID_Match, Request_Status) VALUES ($uidInt, $newMatchId, 'ACCEPTED')");
                }
            }

            $conn->query("UPDATE CLUB_ITEMS SET Is_Converted_To_Public = TRUE WHERE ID_Item = $itemId");
            sendJson(["success" => true, "missing_slots" => $missingSlots, "id_match" => $newMatchId]);
        } else {
            sendJson(["success" => false, "error" => "Poll not found"], 404);
        }
    }

    // 16. EVENT MATCH CHAT
    elseif ($action === 'get_match_messages') {
        $matchId = intval($_REQUEST['id_match'] ?? 1);
        $res = $conn->query("SELECT * FROM MATCH_MESSAGES WHERE ID_Match = $matchId ORDER BY ID_Msg ASC");
        $msgs = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $msgs[] = [
                    "id_msg" => intval($row['ID_Msg']),
                    "id_sender" => intval($row['ID_Sender']),
                    "sender_name" => $row['Sender_Name'],
                    "message_text" => $row['Message_Text'],
                    "created_at" => substr($row['Created_At'] ?? '19:30', 0, 5)
                ];
            }
        }
        sendJson($msgs);
    }
    elseif ($action === 'send_match_message') {
        $matchId    = intval($_REQUEST['id_match'] ?? 1);
        $senderId   = intval($_REQUEST['id_sender'] ?? 1);
        $senderName = $conn->real_escape_string($_REQUEST['sender_name'] ?? 'Player');
        $text       = $conn->real_escape_string(trim($_REQUEST['message_text'] ?? ''));
        $nowTime    = date('H:i');
        if (!empty($text)) {
            $conn->query("INSERT INTO MATCH_MESSAGES (ID_Match, ID_Sender, Sender_Name, Message_Text, Created_At) VALUES ($matchId, $senderId, '$senderName', '$text', '$nowTime')");
        }
        sendJson(["success" => true]);
    }

    // 17. GET CLUBS LIST (Con Inviti Pendenti, Codice Invito e filtro Privacy)
    elseif ($action === 'get_clubs') {
        $userId = strval(intval($_REQUEST['id_user'] ?? 1));
        $res = $conn->query("SELECT * FROM CLUBS ORDER BY ID_Club ASC");
        $clubs = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $cName = $conn->real_escape_string($row['Club_Name']);
                $members = array_values(array_filter(array_map('trim', explode(',', $row['Member_IDs'] ?? ''))));
                $invited = array_values(array_filter(array_map('trim', explode(',', $row['Invited_IDs'] ?? ''))));
                $isMember = in_array($userId, $members);
                $isInvited = !$isMember && in_array($userId, $invited);

                $lastRes = $conn->query("SELECT Item_Type, Sender_Name, Message_Text, Created_At FROM CLUB_ITEMS WHERE Club_Name = '$cName' ORDER BY ID_Item DESC LIMIT 1");
                $lastMsg = "No messages yet. Tap to start chatting!";
                $lastTime = "";
                if ($lastRes && $lRow = $lastRes->fetch_assoc()) {
                    $prefix = $lRow['Item_Type'] === 'POLL' ? "📊 [Poll] " : ($lRow['Sender_Name'] . ": ");
                    $lastMsg = $prefix . $lRow['Message_Text'];
                    $lastTime = substr($lRow['Created_At'] ?? '', 0, 5);
                }

                $clubs[] = [
                    "id_club" => intval($row['ID_Club']),
                    "club_name" => $row['Club_Name'],
                    "description" => $row['Description'] ?? '',
                    "sport_category" => $row['Sport_Category'] ?? 'Football',
                    "invite_code" => $row['Invite_Code'] ?? ('CLUB-' . $row['ID_Club']),
                    "is_private" => (bool)($row['Is_Private'] ?? false),
                    "id_creator" => intval($row['ID_Creator']),
                    "member_count" => count($members),
                    "is_member" => $isMember,
                    "is_invited" => $isInvited,
                    "last_message" => $lastMsg,
                    "last_time" => $lastTime
                ];
            }
        }
        sendJson($clubs);
    }

    // 18. CREATE NEW CLUB (Genera Invite_Code automatico e supporta Private Club)
    elseif ($action === 'create_club') {
        $clubName  = $conn->real_escape_string(trim($_REQUEST['club_name'] ?? ''));
        $desc      = $conn->real_escape_string(trim($_REQUEST['description'] ?? 'Amateur sports club'));
        $sportCat  = $conn->real_escape_string($_REQUEST['sport_category'] ?? 'Football');
        $isPrivate = intval($_REQUEST['is_private'] ?? 0);
        $userId    = intval($_REQUEST['id_user'] ?? 1);
        $userName  = $conn->real_escape_string($_REQUEST['user_name'] ?? 'Organizer');
        $nowTime   = date('H:i');

        if (empty($clubName)) {
            sendJson(["success" => false, "error" => "Club name is required"], 400);
        }

        $prefix = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $clubName), 0, 4));
        if (strlen($prefix) < 2) $prefix = "CLUB";
        $inviteCode = $prefix . '-' . rand(100, 999);

        if ($conn->query("INSERT INTO CLUBS (Club_Name, Description, Sport_Category, Invite_Code, Is_Private, ID_Creator, Member_IDs) VALUES ('$clubName', '$desc', '$sportCat', '$inviteCode', $isPrivate, $userId, '$userId')")) {
            $conn->query("INSERT INTO CLUB_ITEMS (Club_Name, ID_Sender, Sender_Name, Item_Type, Message_Text, Created_At) VALUES ('$clubName', $userId, '$userName', 'MESSAGE', 'Welcome everyone to $clubName! Invite Code: $inviteCode', '$nowTime')");
            sendJson(["success" => true, "invite_code" => $inviteCode, "message" => "Club created! Code: $inviteCode"]);
        } else {
            sendJson(["success" => false, "error" => "A club with this name already exists."], 409);
        }
    }

    // 19. JOIN CLUB (O accetta un invito pendente)
    elseif ($action === 'join_club') {
        $clubId = intval($_REQUEST['id_club'] ?? 0);
        $userId = strval(intval($_REQUEST['id_user'] ?? 1));
        $res = $conn->query("SELECT Member_IDs, Invited_IDs FROM CLUBS WHERE ID_Club = $clubId LIMIT 1");
        if ($res && $row = $res->fetch_assoc()) {
            $members = array_values(array_filter(array_map('trim', explode(',', $row['Member_IDs'] ?? ''))));
            $invited = array_values(array_filter(array_map('trim', explode(',', $row['Invited_IDs'] ?? ''))));
            if (!in_array($userId, $members)) $members[] = $userId;
            $invited = array_diff($invited, [$userId]);

            $mStr = $conn->real_escape_string(implode(',', array_unique($members)));
            $iStr = $conn->real_escape_string(implode(',', array_unique($invited)));
            $conn->query("UPDATE CLUBS SET Member_IDs = '$mStr', Invited_IDs = '$iStr' WHERE ID_Club = $clubId");
        }
        sendJson(["success" => true]);
    }

    // 20. LEAVE CLUB / DECLINE INVITE
    elseif ($action === 'leave_club') {
        $clubId = intval($_REQUEST['id_club'] ?? 0);
        $userId = strval(intval($_REQUEST['id_user'] ?? 1));
        $res = $conn->query("SELECT Member_IDs, Invited_IDs FROM CLUBS WHERE ID_Club = $clubId LIMIT 1");
        if ($res && $row = $res->fetch_assoc()) {
            $members = array_values(array_filter(array_map('trim', explode(',', $row['Member_IDs'] ?? ''))));
            $invited = array_values(array_filter(array_map('trim', explode(',', $row['Invited_IDs'] ?? ''))));
            $members = array_diff($members, [$userId]);
            $invited = array_diff($invited, [$userId]);

            $mStr = $conn->real_escape_string(implode(',', array_unique($members)));
            $iStr = $conn->real_escape_string(implode(',', array_unique($invited)));
            $conn->query("UPDATE CLUBS SET Member_IDs = '$mStr', Invited_IDs = '$iStr' WHERE ID_Club = $clubId");
        }
        sendJson(["success" => true]);
    }

    // 21. JOIN CLUB BY INVITE CODE
    elseif ($action === 'join_club_by_code') {
        $code   = $conn->real_escape_string(strtoupper(trim($_REQUEST['invite_code'] ?? '')));
        $userId = strval(intval($_REQUEST['id_user'] ?? 1));
        $res = $conn->query("SELECT * FROM CLUBS WHERE UPPER(Invite_Code) = '$code' LIMIT 1");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $clubId = intval($row['ID_Club']);
            $members = array_values(array_filter(array_map('trim', explode(',', $row['Member_IDs'] ?? ''))));
            $invited = array_values(array_filter(array_map('trim', explode(',', $row['Invited_IDs'] ?? ''))));
            if (!in_array($userId, $members)) $members[] = $userId;
            $invited = array_diff($invited, [$userId]);

            $mStr = $conn->real_escape_string(implode(',', array_unique($members)));
            $iStr = $conn->real_escape_string(implode(',', array_unique($invited)));
            $conn->query("UPDATE CLUBS SET Member_IDs = '$mStr', Invited_IDs = '$iStr' WHERE ID_Club = $clubId");
            sendJson(["success" => true, "club_name" => $row['Club_Name'], "message" => "Joined " . $row['Club_Name'] . "!"]);
        } else {
            sendJson(["success" => false, "error" => "Invalid invite code. Check the code and try again."], 404);
        }
    }

    // 22. INVITE USER TO CLUB (Per Username, Email o scelta dalla lista utenti)
    elseif ($action === 'invite_to_club') {
        $clubId = intval($_REQUEST['id_club'] ?? 0);
        $targetUser = $conn->real_escape_string(trim($_REQUEST['target_user'] ?? ''));

        $uRes = $conn->query("SELECT ID_User, Name, Surname, Username FROM USERS WHERE Username = '$targetUser' OR Email = '$targetUser' OR ID_User = " . intval($targetUser) . " LIMIT 1");
        if (!$uRes || $uRes->num_rows === 0) {
            sendJson(["success" => false, "error" => "User not found."], 404);
        }
        $uRow = $uRes->fetch_assoc();
        $targetId = strval(intval($uRow['ID_User']));

        $cRes = $conn->query("SELECT Member_IDs, Invited_IDs FROM CLUBS WHERE ID_Club = $clubId LIMIT 1");
        if ($cRes && $cRow = $cRes->fetch_assoc()) {
            $members = array_values(array_filter(array_map('trim', explode(',', $cRow['Member_IDs'] ?? ''))));
            if (in_array($targetId, $members)) {
                sendJson(["success" => false, "error" => $uRow['Name'] . " is already a member of this club!"]);
            }
            $invited = array_values(array_filter(array_map('trim', explode(',', $cRow['Invited_IDs'] ?? ''))));
            if (!in_array($targetId, $invited)) $invited[] = $targetId;
            $iStr = $conn->real_escape_string(implode(',', array_unique($invited)));
            $conn->query("UPDATE CLUBS SET Invited_IDs = '$iStr' WHERE ID_Club = $clubId");
            sendJson(["success" => true, "message" => "Invitation sent to " . $uRow['Name'] . " " . $uRow['Surname'] . " (@" . $uRow['Username'] . ")!"]);
        } else {
            sendJson(["success" => false, "error" => "Club not found."], 404);
        }
    }

    // 23. GET ALL USERS (Per mostrare i giocatori invitabili nel Club)
    elseif ($action === 'get_all_users') {
        $res = $conn->query("SELECT ID_User, Name, Surname, Username, City, Ability_Level, Favorite_Sports FROM USERS ORDER BY Name ASC");
        $users = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $users[] = [
                    "id_user" => intval($r['ID_User']),
                    "full_name" => trim($r['Name'] . ' ' . $r['Surname']),
                    "username" => $r['Username'],
                    "city" => $r['City'] ?? 'Kaunas',
                    "level" => $r['Ability_Level'] ?? 'Intermediate',
                    "favorite_sports" => $r['Favorite_Sports'] ?? ''
                ];
            }
        }
        sendJson($users);
    }

    $conn->close();
} catch (Throwable $e) {
    sendJson(["success" => false, "error" => "Server exception: " . $e->getMessage()], 500);
}
?>