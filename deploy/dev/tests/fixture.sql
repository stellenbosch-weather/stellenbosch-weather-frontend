-- Synthetic MariaDB fixture for CI only, with the same row counts as the local sample.
CREATE TABLE SB_TMin (
    Date DATE, Time TIME, TimeStamp DATETIME PRIMARY KEY, Record INT,
    AirTC_Avg DOUBLE, Rain_1_Tot DOUBLE
);
CREATE TABLE weatheDataDownload (
    ID INT AUTO_INCREMENT PRIMARY KEY, DateTime TIMESTAMP, IP VARCHAR(15),
    Email TEXT NOT NULL, Post TEXT NOT NULL, Time INT NOT NULL
);
INSERT INTO SB_TMin
SELECT DATE(stamp), TIME(stamp), stamp, seq, 20, 0
FROM (
    SELECT seq, TIMESTAMPADD(MINUTE, seq, '2026-08-01 00:00:00') AS stamp
    FROM seq_0_to_91980
) AS samples WHERE DATE(stamp) <> '2026-10-01';
INSERT INTO SB_TMin
SELECT '2026-11-10', SEC_TO_TIME(seq * 60),
       TIMESTAMPADD(MINUTE, seq, '2026-11-10 00:00:00'), seq, 20, 0
FROM seq_0_to_1439;
