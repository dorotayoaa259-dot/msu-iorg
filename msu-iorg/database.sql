-- MSU iOrg database script (MySQL 8.0 / MariaDB 10.4+)
-- WARNING: running this again DELETES all existing data.
DROP DATABASE IF EXISTS msu_iorg;
CREATE DATABASE msu_iorg CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE msu_iorg;

CREATE TABLE roles (
  role_id   INT PRIMARY KEY,
  role_name VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE categories (
  category_id   INT AUTO_INCREMENT PRIMARY KEY,
  category_name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE organizations (
  organization_id         INT AUTO_INCREMENT PRIMARY KEY,
  category_id             INT NOT NULL,
  organization_name       VARCHAR(150) NOT NULL UNIQUE,
  description             TEXT NOT NULL,
  mission_vision          TEXT NULL,
  logo_path               VARCHAR(255) NULL,
  contact_details         VARCHAR(255) NULL,
  membership_requirements TEXT NULL,
  status                  ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  submission_status       ENUM('Open','Closed') NOT NULL DEFAULT 'Open',
  date_created            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_org_category FOREIGN KEY (category_id) REFERENCES categories(category_id)
) ENGINE=InnoDB;

CREATE TABLE users (
  user_id         INT AUTO_INCREMENT PRIMARY KEY,
  role_id         INT NOT NULL,
  organization_id INT NULL,                 -- set only for Org Admins (BR-04)
  full_name       VARCHAR(120) NOT NULL,
  student_id      VARCHAR(20) NULL UNIQUE,
  college         VARCHAR(120) NULL,
  email           VARCHAR(150) NOT NULL UNIQUE,
  password_hash   VARCHAR(255) NOT NULL,
  status          ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  failed_logins   INT NOT NULL DEFAULT 0,   -- login throttling (NFR-002.6)
  locked_until    DATETIME NULL,            -- login throttling (NFR-002.6)
  date_registered DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_user_role FOREIGN KEY (role_id) REFERENCES roles(role_id),
  CONSTRAINT fk_user_org  FOREIGN KEY (organization_id) REFERENCES organizations(organization_id)
) ENGINE=InnoDB;

CREATE TABLE officers (
  officer_id      INT AUTO_INCREMENT PRIMARY KEY,
  organization_id INT NOT NULL,
  officer_name    VARCHAR(120) NOT NULL,
  position        VARCHAR(80) NOT NULL,
  display_order   INT NOT NULL DEFAULT 0,
  CONSTRAINT fk_officer_org FOREIGN KEY (organization_id) REFERENCES organizations(organization_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE announcements (
  announcement_id INT AUTO_INCREMENT PRIMARY KEY,
  organization_id INT NOT NULL,
  posted_by       INT NOT NULL,
  post_type       ENUM('Announcement','Event') NOT NULL DEFAULT 'Announcement',
  title           VARCHAR(150) NOT NULL,
  details         TEXT NOT NULL,
  event_date      DATETIME NULL,
  venue           VARCHAR(150) NULL,
  date_posted     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_post_org  FOREIGN KEY (organization_id) REFERENCES organizations(organization_id),
  CONSTRAINT fk_post_user FOREIGN KEY (posted_by) REFERENCES users(user_id),
  INDEX idx_post_date (date_posted)
) ENGINE=InnoDB;

CREATE TABLE membership_applications (
  application_id     INT AUTO_INCREMENT PRIMARY KEY,
  student_user_id    INT NOT NULL,
  organization_id    INT NOT NULL,
  reviewed_by        INT NULL,
  year_level         VARCHAR(20) NOT NULL,
  program            VARCHAR(100) NOT NULL,
  contact_number     VARCHAR(20) NOT NULL,
  reason_for_joining TEXT NOT NULL,
  status             ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  remark             VARCHAR(500) NULL,
  date_submitted     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_reviewed      DATETIME NULL,
  CONSTRAINT fk_app_student  FOREIGN KEY (student_user_id) REFERENCES users(user_id),
  CONSTRAINT fk_app_org      FOREIGN KEY (organization_id) REFERENCES organizations(organization_id),
  CONSTRAINT fk_app_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(user_id),
  INDEX idx_app_org_status (organization_id, status)
) ENGINE=InnoDB;

CREATE TABLE members (
  member_id       INT AUTO_INCREMENT PRIMARY KEY,
  user_id         INT NOT NULL,
  organization_id INT NOT NULL,
  application_id  INT NOT NULL UNIQUE,
  status          ENUM('Active','Removed') NOT NULL DEFAULT 'Active',
  date_joined     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_removed    DATETIME NULL,
  CONSTRAINT fk_mem_user FOREIGN KEY (user_id) REFERENCES users(user_id),
  CONSTRAINT fk_mem_org  FOREIGN KEY (organization_id) REFERENCES organizations(organization_id),
  CONSTRAINT fk_mem_app  FOREIGN KEY (application_id) REFERENCES membership_applications(application_id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
  notification_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id         INT NOT NULL,
  message         VARCHAR(255) NOT NULL,
  link            VARCHAR(255) NOT NULL,
  is_read         TINYINT(1) NOT NULL DEFAULT 0,
  date_created    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(user_id),
  INDEX idx_notif_user (user_id, is_read)
) ENGINE=InnoDB;

-- ===== Seed data (NFR-005.2) =====
INSERT INTO roles (role_id, role_name) VALUES (1,'Student'),(2,'Org Admin'),(3,'OSA Admin');
INSERT INTO categories (category_name) VALUES ('Academic'),('Cultural'),('Religious'),('Sports');

-- Sample organizations for testing and demo. Edit or deactivate them before real use.
INSERT INTO organizations (category_id, organization_name, description, mission_vision, contact_details, membership_requirements) VALUES
(1,'CICS Developers Circle (Sample)','A student community for programming, web development, and tech talks.','To grow skilled and ethical developers at MSU.','devcircle@example.com','Any CICS student. Willing to attend weekly sessions.'),
(2,'Heritage Dance Ensemble (Sample)','Preserves and performs traditional Mindanao dances.','To keep our cultural heritage alive through performance.','heritage@example.com','Attend the orientation. Practice twice a week.'),
(3,'Interfaith Youth Fellowship (Sample)','Promotes dialogue, service, and fellowship among students of different faiths.',NULL,'fellowship@example.com','Open to all students.'),
(4,'Campus Chess Club (Sample)','Casual and competitive chess for all levels.',NULL,'chess@example.com','Beginners welcome.');

-- The first OSA Admin account is created by opening setup.php in the browser,
-- because the password must be hashed by PHP's password_hash().
