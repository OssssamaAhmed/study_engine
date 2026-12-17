# Study Engine — Update 68

**What's new:** Research prompt now carries your earlier phases' projects (summary, score, open audit problems) and makes the next phase's project an extension of your latest project instead of a new unrelated one. Works from each copy's own saved project brief.

## How to install (5 minutes, your data is safe)

1. Copy this whole `update-…` folder to the computer that runs Study Engine (a USB stick is fine).
2. Close the app if it is running (press `Ctrl+C` in the `php artisan serve` window).
3. Open PowerShell inside this folder: hold **Shift**, right-click an empty spot, choose **"Open PowerShell window here"**.
4. Run:
   ```
   powershell -ExecutionPolicy Bypass -File .\apply-update.ps1
   ```
5. When asked, type the full path of the Study Engine folder (the one containing the `artisan` file) and press Enter.
6. Start the app again: `php artisan serve`.

Your data is **never touched**: missions, concepts, scores, chat, your name, personal instructions, API keys
and the database stay exactly as they are. Every replaced file is first backed up into
`backup-before-update-68` inside this folder, so the update can be undone.

## Files in this update (2)

- `app/Services/PhaseService.php`
- `tests/Feature/PhaseResearchPromptTest.php`