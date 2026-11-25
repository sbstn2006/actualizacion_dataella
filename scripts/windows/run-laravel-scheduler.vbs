Option Explicit

Dim fileSystem, shell, scriptDirectory, projectDirectory
Dim phpPath, artisanPath, logPath, command, exitCode, logFile

Set fileSystem = CreateObject("Scripting.FileSystemObject")
Set shell = CreateObject("WScript.Shell")

scriptDirectory = fileSystem.GetParentFolderName(WScript.ScriptFullName)
projectDirectory = fileSystem.GetParentFolderName(fileSystem.GetParentFolderName(scriptDirectory))
phpPath = "C:\php84\php.exe"
artisanPath = fileSystem.BuildPath(projectDirectory, "artisan")
logPath = fileSystem.BuildPath(projectDirectory, "storage\logs\scheduler.log")

command = "cmd.exe /d /s /c " & Chr(34) & Chr(34) & phpPath & Chr(34) & " " & _
    Chr(34) & artisanPath & Chr(34) & " schedule:run --no-interaction >> " & _
    Chr(34) & logPath & Chr(34) & " 2>&1" & Chr(34)

exitCode = shell.Run(command, 0, True)

Set logFile = fileSystem.OpenTextFile(logPath, 8, True)
logFile.WriteLine Now & " scheduler_exit_code=" & exitCode
logFile.Close
