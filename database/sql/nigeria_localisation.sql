-- Nigeria localisation for an EXISTING database (fresh installs already have this).
-- Run: mysql -u root -p <database_name> < database/sql/nigeria_localisation.sql
-- Replaces the 37 Indian GST states with the 36 Nigerian states + FCT, keeping ids 1-37
-- so existing outlet/customer state references stay valid; sets the company to Lagos time.
SET NAMES utf8mb4;

UPDATE `states` SET `state_code`='AB', `state_name`='Abia', `type`='State', `updated_at`=NOW() WHERE `id`=1;
UPDATE `states` SET `state_code`='AD', `state_name`='Adamawa', `type`='State', `updated_at`=NOW() WHERE `id`=2;
UPDATE `states` SET `state_code`='AK', `state_name`='Akwa Ibom', `type`='State', `updated_at`=NOW() WHERE `id`=3;
UPDATE `states` SET `state_code`='AN', `state_name`='Anambra', `type`='State', `updated_at`=NOW() WHERE `id`=4;
UPDATE `states` SET `state_code`='BA', `state_name`='Bauchi', `type`='State', `updated_at`=NOW() WHERE `id`=5;
UPDATE `states` SET `state_code`='BY', `state_name`='Bayelsa', `type`='State', `updated_at`=NOW() WHERE `id`=6;
UPDATE `states` SET `state_code`='BE', `state_name`='Benue', `type`='State', `updated_at`=NOW() WHERE `id`=7;
UPDATE `states` SET `state_code`='BO', `state_name`='Borno', `type`='State', `updated_at`=NOW() WHERE `id`=8;
UPDATE `states` SET `state_code`='CR', `state_name`='Cross River', `type`='State', `updated_at`=NOW() WHERE `id`=9;
UPDATE `states` SET `state_code`='DE', `state_name`='Delta', `type`='State', `updated_at`=NOW() WHERE `id`=10;
UPDATE `states` SET `state_code`='EB', `state_name`='Ebonyi', `type`='State', `updated_at`=NOW() WHERE `id`=11;
UPDATE `states` SET `state_code`='ED', `state_name`='Edo', `type`='State', `updated_at`=NOW() WHERE `id`=12;
UPDATE `states` SET `state_code`='EK', `state_name`='Ekiti', `type`='State', `updated_at`=NOW() WHERE `id`=13;
UPDATE `states` SET `state_code`='EN', `state_name`='Enugu', `type`='State', `updated_at`=NOW() WHERE `id`=14;
UPDATE `states` SET `state_code`='FC', `state_name`='Federal Capital Territory', `type`='Federal Capital Territory', `updated_at`=NOW() WHERE `id`=15;
UPDATE `states` SET `state_code`='GO', `state_name`='Gombe', `type`='State', `updated_at`=NOW() WHERE `id`=16;
UPDATE `states` SET `state_code`='IM', `state_name`='Imo', `type`='State', `updated_at`=NOW() WHERE `id`=17;
UPDATE `states` SET `state_code`='JI', `state_name`='Jigawa', `type`='State', `updated_at`=NOW() WHERE `id`=18;
UPDATE `states` SET `state_code`='KD', `state_name`='Kaduna', `type`='State', `updated_at`=NOW() WHERE `id`=19;
UPDATE `states` SET `state_code`='KN', `state_name`='Kano', `type`='State', `updated_at`=NOW() WHERE `id`=20;
UPDATE `states` SET `state_code`='KT', `state_name`='Katsina', `type`='State', `updated_at`=NOW() WHERE `id`=21;
UPDATE `states` SET `state_code`='KE', `state_name`='Kebbi', `type`='State', `updated_at`=NOW() WHERE `id`=22;
UPDATE `states` SET `state_code`='KO', `state_name`='Kogi', `type`='State', `updated_at`=NOW() WHERE `id`=23;
UPDATE `states` SET `state_code`='KW', `state_name`='Kwara', `type`='State', `updated_at`=NOW() WHERE `id`=24;
UPDATE `states` SET `state_code`='LA', `state_name`='Lagos', `type`='State', `updated_at`=NOW() WHERE `id`=25;
UPDATE `states` SET `state_code`='NA', `state_name`='Nasarawa', `type`='State', `updated_at`=NOW() WHERE `id`=26;
UPDATE `states` SET `state_code`='NI', `state_name`='Niger', `type`='State', `updated_at`=NOW() WHERE `id`=27;
UPDATE `states` SET `state_code`='OG', `state_name`='Ogun', `type`='State', `updated_at`=NOW() WHERE `id`=28;
UPDATE `states` SET `state_code`='ON', `state_name`='Ondo', `type`='State', `updated_at`=NOW() WHERE `id`=29;
UPDATE `states` SET `state_code`='OS', `state_name`='Osun', `type`='State', `updated_at`=NOW() WHERE `id`=30;
UPDATE `states` SET `state_code`='OY', `state_name`='Oyo', `type`='State', `updated_at`=NOW() WHERE `id`=31;
UPDATE `states` SET `state_code`='PL', `state_name`='Plateau', `type`='State', `updated_at`=NOW() WHERE `id`=32;
UPDATE `states` SET `state_code`='RI', `state_name`='Rivers', `type`='State', `updated_at`=NOW() WHERE `id`=33;
UPDATE `states` SET `state_code`='SO', `state_name`='Sokoto', `type`='State', `updated_at`=NOW() WHERE `id`=34;
UPDATE `states` SET `state_code`='TA', `state_name`='Taraba', `type`='State', `updated_at`=NOW() WHERE `id`=35;
UPDATE `states` SET `state_code`='YO', `state_name`='Yobe', `type`='State', `updated_at`=NOW() WHERE `id`=36;
UPDATE `states` SET `state_code`='ZA', `state_name`='Zamfara', `type`='State', `updated_at`=NOW() WHERE `id`=37;

UPDATE `companies` SET `zone_name`='Africa/Lagos' WHERE `zone_name`='Asia/Dhaka';
UPDATE `companies` SET `phone`='+234 801 234 5678' WHERE `phone` LIKE '+880%';
UPDATE `outlets` SET `phone`='+234 801 234 5678' WHERE `phone` LIKE '+880%';
