# Compile a gettext .po file into a binary .mo file (no msgfmt required).
param(
    [Parameter(Mandatory = $true)][string]$PoPath,
    [Parameter(Mandatory = $true)][string]$MoPath
)

function Get-PoEntries {
    param([string]$Text)

    $entries = @()
    $msgid = $null
    $msgstr = $null
    $mode = $null
    $buf = New-Object System.Text.StringBuilder

    function Flush-String {
        param($currentMode, $builder, [ref]$idRef, [ref]$strRef)
        if ($null -eq $currentMode) { return }
        $value = $builder.ToString()
        if ($currentMode -eq 'msgid') { $idRef.Value = $value }
        elseif ($currentMode -eq 'msgstr') { $strRef.Value = $value }
        [void]$builder.Clear()
    }

    foreach ($rawLine in ($Text -split "`r?`n")) {
        $line = $rawLine
        if ($line -match '^\s*#') { continue }

        if ($line -match '^msgid\s+"(.*)"\s*$') {
            if ($null -ne $msgid -and $null -ne $msgstr) {
                $entries += [pscustomobject]@{ Msgid = $msgid;Msgstr = $msgstr }
            }
            Flush-String $mode $buf ([ref]$msgid) ([ref]$msgstr)
            $msgid = $null
            $msgstr = $null
            $mode = 'msgid'
            [void]$buf.Clear()
            [void]$buf.Append((ConvertFrom-PoQuoted $Matches[1]))
            continue
        }

        if ($line -match '^msgstr\s+"(.*)"\s*$') {
            Flush-String $mode $buf ([ref]$msgid) ([ref]$msgstr)
            $mode = 'msgstr'
            [void]$buf.Clear()
            [void]$buf.Append((ConvertFrom-PoQuoted $Matches[1]))
            continue
        }

        if ($line -match '^"(.*)"\s*$') {
            [void]$buf.Append((ConvertFrom-PoQuoted $Matches[1]))
            continue
        }

        if ($line.Trim() -eq '') {
            Flush-String $mode $buf ([ref]$msgid) ([ref]$msgstr)
            $mode = $null
            if ($null -ne $msgid -and $null -ne $msgstr) {
                $entries += [pscustomobject]@{ Msgid = $msgid;Msgstr = $msgstr }
                $msgid = $null
                $msgstr = $null
            }
        }
    }

    Flush-String $mode $buf ([ref]$msgid) ([ref]$msgstr)
    if ($null -ne $msgid -and $null -ne $msgstr) {
        $entries += [pscustomobject]@{ Msgid = $msgid;Msgstr = $msgstr }
    }

    return $entries
}

function ConvertFrom-PoQuoted {
    param([string]$s)
    $s = $s -replace '\\n', "`n"
    $s = $s -replace '\\t', "`t"
    $s = $s -replace '\\r', "`r"
    $s = $s -replace '\\"', '"'
    $s = $s -replace '\\\\', '\'
    return $s
}

function Write-MoFile {
    param($Entries, [string]$Path)

    $utf8 = New-Object System.Text.UTF8Encoding $false
    $pairs = @()
    foreach ($e in $Entries) {
        if ($null -eq $e.Msgid) { continue }
        # Skip header-only empty msgid for original catalog? Keep it — required by gettext.
        $idBytes = $utf8.GetBytes([string]$e.Msgid)
        $strBytes = $utf8.GetBytes([string]$e.Msgstr)
        $pairs += [pscustomobject]@{
            Id     = $idBytes
            Str    = $strBytes
            IdText = [string]$e.Msgid
        }
    }

    $pairs = $pairs | Sort-Object { $_.IdText }

    $count = $pairs.Count
    $headerSize = 28
    $tableSize = $count * 8
    $idsOffset = $headerSize
    $strsOffset = $idsOffset + $tableSize
    $dataOffset = $strsOffset + $tableSize

    $idTable = New-Object System.Collections.Generic.List[byte]
    $strTable = New-Object System.Collections.Generic.List[byte]
    $data = New-Object System.Collections.Generic.List[byte]
    $offset = $dataOffset

    foreach ($p in $pairs) {
        # id length + offset
        $idTable.AddRange([BitConverter]::GetBytes([int32]$p.Id.Length))
        $idTable.AddRange([BitConverter]::GetBytes([int32]$offset))
        $data.AddRange($p.Id)
        $data.Add(0)
        $offset += $p.Id.Length + 1
    }

    foreach ($p in $pairs) {
        $strTable.AddRange([BitConverter]::GetBytes([int32]$p.Str.Length))
        $strTable.AddRange([BitConverter]::GetBytes([int32]$offset))
        $data.AddRange($p.Str)
        $data.Add(0)
        $offset += $p.Str.Length + 1
    }

    $ms = New-Object System.IO.MemoryStream
    $bw = New-Object System.IO.BinaryWriter $ms
    $bw.Write([uint32]0x950412de) # magic
    $bw.Write([uint32]0)          # revision
    $bw.Write([uint32]$count)
    $bw.Write([uint32]$idsOffset)
    $bw.Write([uint32]$strsOffset)
    $bw.Write([uint32]0)          # hash size
    $bw.Write([uint32]0)          # hash offset
    $bw.Write($idTable.ToArray())
    $bw.Write($strTable.ToArray())
    $bw.Write($data.ToArray())
    $bw.Flush()

    [System.IO.File]::WriteAllBytes($Path, $ms.ToArray())
    $bw.Dispose()
    $ms.Dispose()
}

$poText = [System.IO.File]::ReadAllText($PoPath)
$entries = Get-PoEntries -Text $poText
Write-MoFile -Entries $entries -Path $MoPath
Write-Output "Wrote $MoPath ($($entries.Count) entries)"
