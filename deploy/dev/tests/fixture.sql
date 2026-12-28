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

-- Isolated observation fixtures. Keep the original export sample unchanged.
INSERT INTO SB_TMin
SELECT DATE(stamp), TIME(stamp), stamp, seq, 12, IF(seq % 10 = 0, 0.25, 0)
FROM (
    SELECT seq, TIMESTAMPADD(MINUTE, seq, '2024-02-01 00:00:00') AS stamp
    FROM seq_0_to_41759
) AS february;
SET time_zone = '+02:00';
CREATE TABLE WeatherMM (ID int, timestamp timestamp, tempout float, arcint int);
INSERT INTO WeatherMM VALUES (1,'2011-02-01 00:00:00',18,10),(2,'2011-02-01 00:10:00',20,10);
INSERT INTO WeatherMM VALUES (3,'2009-06-01 12:00:00',16,10);
CREATE TABLE WeatherEE LIKE WeatherMM;
INSERT INTO WeatherEE VALUES (1,'2011-02-01 00:00:00',25,1);
CREATE TABLE Weather_mmroof (ID int, timestamp datetime, tempout float, arcint int);
INSERT INTO Weather_mmroof VALUES (1,'2014-06-13 00:15:00',7.7,15);
CREATE TABLE Weather_decingel (id int, DateTime datetime, Temperature double, Rain double);
INSERT INTO Weather_decingel VALUES (1,'2014-02-03 18:28:55',23.3,9),
 (2,'2014-02-03 21:59:55',21,9),(3,'2014-02-03 22:00:55',19,9);
CREATE TABLE Weather_rainmeter (ID int, Datetime datetime, Rain_mm float, Humidity int);
INSERT INTO Weather_rainmeter VALUES (1,'2014-02-03 20:28:00',0,102),
 (2,'2014-02-03 20:28:00',1.51,60),(3,'2014-02-04 02:00:00',1.51,60);
CREATE TABLE Elsenburg (Date date PRIMARY KEY, AveT float, Rain float);
INSERT INTO Elsenburg VALUES ('2012-04-30',16.63,58.8),('2012-05-01',14.86,0.5),
 ('2013-09-30',NULL,NULL);

-- A full year to exercise the upper summary range under concurrent load.
INSERT INTO SB_TMin
SELECT DATE(stamp), TIME(stamp), stamp, seq, 18, 0
FROM (
    SELECT seq, TIMESTAMPADD(MINUTE, seq, '2023-01-01 00:00:00') AS stamp
    FROM seq_0_to_525599
) AS samples;

-- Midnight logger records close the preceding day. Daily totals survive a minute outage.
ALTER TABLE SB_TMin ADD COLUMN Rain_1_Accumulated DOUBLE NULL;
CREATE TABLE SB_TDaily (TimeStamp DATETIME PRIMARY KEY, Rain_1_Tot DOUBLE);
INSERT INTO SB_TDaily SELECT TIMESTAMPADD(DAY,seq,'2026-11-01 00:00:00'),0.1 FROM seq_1_to_30;

-- Force a page break inside a run of duplicated timestamps, ordered by ID.
INSERT INTO Weather_rainmeter
SELECT seq+100, '2014-06-01 12:00:00', seq, 50 FROM seq_1_to_1000;
