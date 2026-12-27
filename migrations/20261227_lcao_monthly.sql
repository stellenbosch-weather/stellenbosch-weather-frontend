-- Calendar month labelled by its first day. Superseded versions have Active=NULL.
CREATE TABLE LCAO_Monthly (
    Revision BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    MonthStart DATE NOT NULL,
    Rain_mm DECIMAL(5,1) UNSIGNED NOT NULL,
    Active TINYINT UNSIGNED DEFAULT 1,
    ImportedUTC DATETIME NOT NULL,
    CheckedUTC DATETIME NOT NULL,
    UNIQUE KEY current_month (MonthStart, Active)
) ENGINE=InnoDB;
