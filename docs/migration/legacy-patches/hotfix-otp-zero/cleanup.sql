-- HOTFIX (OTP zero), step 3. Run once, after the code change is live.
-- Clears every "used" OTP that CI3 stored as 0, so no row can match a guessed 0 any more.
-- It touches only rows whose login_otp is exactly 0. Nobody is logged out; people with a
-- pending (unused) OTP keep it.

SELECT COUNT(*) AS rows_to_clear FROM staff WHERE login_otp = 0;

UPDATE staff SET login_otp = NULL WHERE login_otp = 0;

SELECT COUNT(*) AS rows_left_at_zero FROM staff WHERE login_otp = 0;  -- expect 0
