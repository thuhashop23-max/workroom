param(
    [string]$Message = "chore: update NexCall AI"
)

$ErrorActionPreference = "Stop"
Set-Location $PSScriptRoot

Write-Host "=== NexCall AI One-Push System ===" -ForegroundColor Cyan

# Ensure we are on main
$branch = (git rev-parse --abbrev-ref HEAD).Trim()
if ($branch -ne "main") {
    Write-Host "Switching to main branch..." -ForegroundColor Yellow
    git checkout main
}

# Stage & commit if there are changes
$status = git status --porcelain
if ($status) {
    git add -A
    git commit -m $Message
} else {
    Write-Host "Working tree clean; pushing existing commits..." -ForegroundColor Gray
}

Write-Host "Pushing to GitHub (origin/main)..." -ForegroundColor Cyan
git push -u origin main

Write-Host ""
Write-Host "Push complete! GitHub Actions is now running tests, building React + Laravel, and updating the 'deploy' branch for automatic Hostinger deployment to https://workroom.thuhashop.com" -ForegroundColor Green
