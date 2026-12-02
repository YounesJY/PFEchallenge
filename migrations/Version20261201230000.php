<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schéma initial : catalogue (œuvre / édition / exemplaire), adhérents,
 * prêts, réservations, transferts, pénalités et journal d'import.
 *
 * Généré depuis le mapping Doctrine (doctrine:schema:create --dump-sql), puis
 * vérifié par doctrine:schema:validate et doctrine:migrations:diff.
 */
final class Version20261201230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Initial schema for the mediatheque network';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE subscription_plan (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(32) NOT NULL, name VARCHAR(120) NOT NULL, description LONGTEXT DEFAULT NULL, max_concurrent_loans SMALLINT NOT NULL, loan_duration_days SMALLINT NOT NULL, max_renewals SMALLINT NOT NULL, renewal_duration_days SMALLINT NOT NULL, max_concurrent_reservations SMALLINT NOT NULL, annual_fee NUMERIC(8, 2) NOT NULL, is_active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_EA664B6377153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, display_name VARCHAR(80) DEFAULT NULL, created_at DATETIME NOT NULL, member_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_88BDF3E9E7927C74 (email), UNIQUE INDEX UNIQ_88BDF3E97597D3FE (member_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE work (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, sort_title VARCHAR(255) DEFAULT NULL, subtitle VARCHAR(255) DEFAULT NULL, original_title VARCHAR(255) DEFAULT NULL, original_language VARCHAR(5) DEFAULT NULL, media_type VARCHAR(16) NOT NULL, first_publication_year SMALLINT DEFAULT NULL, description LONGTEXT DEFAULT NULL, cover_url VARCHAR(512) DEFAULT NULL, slug VARCHAR(255) NOT NULL, open_library_work_key VARCHAR(64) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, category_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_534E6880989D9B62 (slug), UNIQUE INDEX UNIQ_534E6880BC693DC3 (open_library_work_key), INDEX IDX_534E688012469DE2 (category_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE work_contribution (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(24) NOT NULL, position SMALLINT NOT NULL, work_id INT NOT NULL, contributor_id INT NOT NULL, INDEX idx_work_contribution_position (work_id, position), UNIQUE INDEX uniq_work_contributor_role (work_id, contributor_id, role), INDEX IDX_E8474CFFBB3453DB (work_id), INDEX IDX_E8474CFF7A19A357 (contributor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE copy (id INT AUTO_INCREMENT NOT NULL, inventory_code VARCHAR(32) NOT NULL, status VARCHAR(16) NOT NULL, copy_condition VARCHAR(16) NOT NULL, is_loanable TINYINT NOT NULL, location_code VARCHAR(64) DEFAULT NULL, acquired_at DATE DEFAULT NULL, acquisition_price NUMERIC(8, 2) DEFAULT NULL, withdrawn_at DATETIME DEFAULT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, edition_id INT NOT NULL, site_id INT NOT NULL, owning_site_id INT NOT NULL, UNIQUE INDEX UNIQ_4DBABB823DB3FFB6 (inventory_code), INDEX idx_copy_site_status (site_id, status), INDEX idx_copy_edition_status (edition_id, status), INDEX IDX_4DBABB8274281A5E (edition_id), INDEX IDX_4DBABB82F6BD1646 (site_id), INDEX IDX_4DBABB823674DF93 (owning_site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reservation (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(16) NOT NULL, requested_at DATETIME NOT NULL, ready_at DATETIME DEFAULT NULL, holds_until DATETIME DEFAULT NULL, notified_at DATETIME DEFAULT NULL, fulfilled_at DATETIME DEFAULT NULL, cancelled_at DATETIME DEFAULT NULL, cancel_reason VARCHAR(16) DEFAULT NULL, notes LONGTEXT DEFAULT NULL, member_id INT NOT NULL, work_id INT NOT NULL, pickup_site_id INT NOT NULL, preferred_edition_id INT DEFAULT NULL, copy_id INT DEFAULT NULL, INDEX idx_reservation_queue (work_id, status, requested_at), INDEX idx_reservation_member_status (member_id, status), INDEX idx_reservation_holds_until (holds_until), INDEX IDX_42C849557597D3FE (member_id), INDEX IDX_42C84955BB3453DB (work_id), INDEX IDX_42C84955999F10EB (pickup_site_id), INDEX IDX_42C84955B9220777 (preferred_edition_id), INDEX IDX_42C84955A8752772 (copy_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition_contribution (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(24) NOT NULL, position SMALLINT NOT NULL, edition_id INT NOT NULL, contributor_id INT NOT NULL, INDEX idx_edition_contribution_position (edition_id, position), UNIQUE INDEX uniq_edition_contributor_role (edition_id, contributor_id, role), INDEX IDX_8B1BF0E074281A5E (edition_id), INDEX IDX_8B1BF0E07A19A357 (contributor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE transfer (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(16) NOT NULL, reason VARCHAR(24) NOT NULL, requested_at DATETIME NOT NULL, received_at DATETIME DEFAULT NULL, cancelled_at DATETIME DEFAULT NULL, notes LONGTEXT DEFAULT NULL, copy_id INT NOT NULL, from_site_id INT NOT NULL, to_site_id INT NOT NULL, reservation_id INT DEFAULT NULL, requested_by_member_id INT DEFAULT NULL, INDEX idx_transfer_copy_status (copy_id, status), INDEX idx_transfer_to_site_status (to_site_id, status), INDEX IDX_4034A3C0A8752772 (copy_id), INDEX IDX_4034A3C070E3F5E9 (from_site_id), INDEX IDX_4034A3C078252BB3 (to_site_id), INDEX IDX_4034A3C0B83297E7 (reservation_id), INDEX IDX_4034A3C0497E6F (requested_by_member_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE contributor (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(16) NOT NULL, first_name VARCHAR(120) DEFAULT NULL, last_name VARCHAR(120) DEFAULT NULL, display_name VARCHAR(180) NOT NULL, sort_name VARCHAR(180) DEFAULT NULL, birth_year SMALLINT DEFAULT NULL, death_year SMALLINT DEFAULT NULL, open_library_key VARCHAR(64) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_DA6F97937D429973 (open_library_key), INDEX idx_contributor_last_name (last_name), INDEX idx_contributor_display_name (display_name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition (id INT AUTO_INCREMENT NOT NULL, isbn13 VARCHAR(13) DEFAULT NULL, isbn10 VARCHAR(10) DEFAULT NULL, publisher VARCHAR(180) DEFAULT NULL, publication_year SMALLINT DEFAULT NULL, language VARCHAR(5) DEFAULT NULL, page_count SMALLINT DEFAULT NULL, binding VARCHAR(32) DEFAULT NULL, cover_url VARCHAR(512) DEFAULT NULL, metadata_source VARCHAR(24) DEFAULT NULL, needs_review TINYINT NOT NULL, raw_open_library_payload JSON DEFAULT NULL, open_library_edition_key VARCHAR(64) DEFAULT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, work_id INT NOT NULL, UNIQUE INDEX UNIQ_A891181F8AA0DA28 (isbn13), UNIQUE INDEX UNIQ_A891181F60207815 (open_library_edition_key), INDEX idx_edition_work_year (work_id, publication_year), INDEX IDX_A891181FBB3453DB (work_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE `member` (id INT AUTO_INCREMENT NOT NULL, card_number VARCHAR(24) NOT NULL, first_name VARCHAR(80) NOT NULL, last_name VARCHAR(80) NOT NULL, email VARCHAR(180) NOT NULL, phone VARCHAR(32) DEFAULT NULL, birth_date DATE DEFAULT NULL, subscription_start_date DATE NOT NULL, subscription_end_date DATE DEFAULT NULL, status VARCHAR(16) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, home_site_id INT DEFAULT NULL, subscription_plan_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_70E4FA78E4AF4C20 (card_number), UNIQUE INDEX UNIQ_70E4FA78E7927C74 (email), INDEX idx_member_status (status), INDEX IDX_70E4FA78439DDD1E (home_site_id), INDEX IDX_70E4FA789B8CE200 (subscription_plan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE site (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(16) NOT NULL, name VARCHAR(120) NOT NULL, address_line VARCHAR(180) DEFAULT NULL, postal_code VARCHAR(10) DEFAULT NULL, city VARCHAR(120) DEFAULT NULL, phone VARCHAR(32) DEFAULT NULL, email VARCHAR(180) DEFAULT NULL, is_active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_694309E477153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE penalty (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(24) NOT NULL, suspension_days SMALLINT NOT NULL, amount NUMERIC(8, 2) NOT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME DEFAULT NULL, status VARCHAR(16) NOT NULL, reason LONGTEXT DEFAULT NULL, member_id INT NOT NULL, loan_id INT DEFAULT NULL, INDEX idx_penalty_member_status (member_id, status), INDEX idx_penalty_ends_at (ends_at), UNIQUE INDEX uniq_penalty_loan_type (loan_id, type), INDEX IDX_AFE28FD87597D3FE (member_id), INDEX IDX_AFE28FD8CE73868F (loan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE loan (id INT AUTO_INCREMENT NOT NULL, loaned_at DATETIME NOT NULL, due_at DATETIME NOT NULL, returned_at DATETIME DEFAULT NULL, renew_count SMALLINT NOT NULL, last_renewed_at DATETIME DEFAULT NULL, status VARCHAR(16) NOT NULL, notes LONGTEXT DEFAULT NULL, copy_id INT NOT NULL, member_id INT NOT NULL, site_id INT NOT NULL, reservation_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_C5D30D03B83297E7 (reservation_id), INDEX idx_loan_copy_status (copy_id, status), INDEX idx_loan_member_status (member_id, status), INDEX idx_loan_due_at (due_at), INDEX IDX_C5D30D03A8752772 (copy_id), INDEX IDX_C5D30D037597D3FE (member_id), INDEX IDX_C5D30D03F6BD1646 (site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE import_log (id INT AUTO_INCREMENT NOT NULL, isbn13 VARCHAR(13) DEFAULT NULL, source VARCHAR(24) NOT NULL, status VARCHAR(16) NOT NULL, message VARCHAR(255) DEFAULT NULL, payload JSON DEFAULT NULL, created_at DATETIME NOT NULL, edition_id INT DEFAULT NULL, performed_by_id INT DEFAULT NULL, INDEX idx_import_log_isbn13 (isbn13), INDEX idx_import_log_created_at (created_at), INDEX IDX_1B52C84574281A5E (edition_id), INDEX IDX_1B52C8452E65C292 (performed_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE category (id INT AUTO_INCREMENT NOT NULL, slug VARCHAR(64) NOT NULL, name VARCHAR(120) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, parent_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_64C19C1989D9B62 (slug), INDEX IDX_64C19C1727ACA70 (parent_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE app_user ADD CONSTRAINT FK_88BDF3E97597D3FE FOREIGN KEY (member_id) REFERENCES `member` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE work ADD CONSTRAINT FK_534E688012469DE2 FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE work_contribution ADD CONSTRAINT FK_E8474CFFBB3453DB FOREIGN KEY (work_id) REFERENCES work (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE work_contribution ADD CONSTRAINT FK_E8474CFF7A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB8274281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB82F6BD1646 FOREIGN KEY (site_id) REFERENCES site (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB823674DF93 FOREIGN KEY (owning_site_id) REFERENCES site (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C849557597D3FE FOREIGN KEY (member_id) REFERENCES `member` (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955BB3453DB FOREIGN KEY (work_id) REFERENCES work (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955999F10EB FOREIGN KEY (pickup_site_id) REFERENCES site (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955B9220777 FOREIGN KEY (preferred_edition_id) REFERENCES edition (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE edition_contribution ADD CONSTRAINT FK_8B1BF0E074281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE edition_contribution ADD CONSTRAINT FK_8B1BF0E07A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C070E3F5E9 FOREIGN KEY (from_site_id) REFERENCES site (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C078252BB3 FOREIGN KEY (to_site_id) REFERENCES site (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0497E6F FOREIGN KEY (requested_by_member_id) REFERENCES `member` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE edition ADD CONSTRAINT FK_A891181FBB3453DB FOREIGN KEY (work_id) REFERENCES work (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE `member` ADD CONSTRAINT FK_70E4FA78439DDD1E FOREIGN KEY (home_site_id) REFERENCES site (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE `member` ADD CONSTRAINT FK_70E4FA789B8CE200 FOREIGN KEY (subscription_plan_id) REFERENCES subscription_plan (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE penalty ADD CONSTRAINT FK_AFE28FD87597D3FE FOREIGN KEY (member_id) REFERENCES `member` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE penalty ADD CONSTRAINT FK_AFE28FD8CE73868F FOREIGN KEY (loan_id) REFERENCES loan (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D037597D3FE FOREIGN KEY (member_id) REFERENCES `member` (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03F6BD1646 FOREIGN KEY (site_id) REFERENCES site (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE import_log ADD CONSTRAINT FK_1B52C84574281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE import_log ADD CONSTRAINT FK_1B52C8452E65C292 FOREIGN KEY (performed_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE category ADD CONSTRAINT FK_64C19C1727ACA70 FOREIGN KEY (parent_id) REFERENCES category (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('SET FOREIGN_KEY_CHECKS = 0');
        foreach ([
            'app_user', 'category', 'contributor', 'copy', 'edition', 'edition_contribution',
            'import_log', 'loan', 'member', 'messenger_messages', 'penalty', 'reservation',
            'site', 'subscription_plan', 'transfer', 'work', 'work_contribution',
        ] as $table) {
            $this->addSql(sprintf('DROP TABLE IF EXISTS `%s`', $table));
        }
        $this->addSql('SET FOREIGN_KEY_CHECKS = 1');
    }
}
