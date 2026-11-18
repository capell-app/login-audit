Administrators get a list of sign-ins to the admin area and failed attempts on both existing and unknown accounts. Each line shows who signed in, on which device and whether it worked, and you can filter the list. A developer switches recording on once, and Diagnostics warns when that step is missing.

Capell marks an attempt as suspicious after repeated failures, or when a device that failed in the last 24 hours then gets in. A new device signing in raises a notification too. Administrators see these in the admin with a link to the list, and the number of failures and their time window are set on the settings screen.

Only global administrators with the right permission can open the list, which is read-only. By default, the address a sign-in came from is not stored. A code made from it is kept, so two sign-ins from the same address still match.

Records are kept for 90 days by default, and a daily clean-up removes older ones. That clean-up needs background jobs running on your server. Open any user in the admin and their sign-in history is listed below their details. Filtered results or the whole list download as a spreadsheet file.
