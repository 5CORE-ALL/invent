const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('agent', {
    getSetup: () => ipcRenderer.invoke('getSetup'),
    saveSetup: (payload) => ipcRenderer.invoke('saveSetup', payload),
    login: (payload) => ipcRenderer.invoke('login', payload),
    googleLogin: () => ipcRenderer.invoke('googleLogin'),
    signOut: () => ipcRenderer.invoke('signOut'),
    getState: () => ipcRenderer.invoke('getState'),
    clockIn: (payload) => ipcRenderer.invoke('clockIn', payload),
    clockOut: (payload) => ipcRenderer.invoke('clockOut', payload),
    openDoneTasks: () => ipcRenderer.invoke('openDoneTasks'),
    openChat: (channelId) => ipcRenderer.invoke('openChat', channelId),
    openAssignTask: () => ipcRenderer.invoke('openAssignTask'),
    sendTaskReminders: (payload) => ipcRenderer.invoke('sendTaskReminders', payload),
    darStatus: () => ipcRenderer.invoke('darStatus'),
    overdueDeclare: () => ipcRenderer.invoke('overdueDeclare'),
    darSubmit: (payload) => ipcRenderer.invoke('darSubmit', payload),
    onRequestClockOut: (cb) => {
        ipcRenderer.on('request-clock-out', () => cb());
    },
    startWorkCheck: () => ipcRenderer.invoke('startWorkCheck'),
    onRequestClockIn: (cb) => {
        ipcRenderer.on('request-clock-in', () => cb());
    },
    pause: () => ipcRenderer.invoke('pause'),
    resume: () => ipcRenderer.invoke('resume'),
    minimizeToTray: () => ipcRenderer.invoke('minimizeToTray'),
    openPortal: () => ipcRenderer.invoke('openPortal'),
    openUpdateDownload: () => ipcRenderer.invoke('openUpdateDownload'),
    snoozeUpdate: () => ipcRenderer.invoke('snoozeUpdate'),
    getAgentVersion: () => ipcRenderer.invoke('getAgentVersion'),
    cameraGetState: () => ipcRenderer.invoke('cameraGetState'),
    cameraPrepare: () => ipcRenderer.invoke('cameraPrepare'),
    cameraStarted: () => ipcRenderer.invoke('cameraStarted'),
    cameraAbort: () => ipcRenderer.invoke('cameraAbort'),
    cameraFrame: (bytes) => ipcRenderer.invoke('cameraFrame', bytes),
    cameraStop: () => ipcRenderer.invoke('cameraStop'),
    onCameraPolicy: (cb) => {
        ipcRenderer.on('camera-policy', (_e, data) => cb(data));
    },
    onCameraRequiredWarning: (cb) => {
        ipcRenderer.on('camera-required-warning', (_e, data) => cb(data));
    },
    onCameraRequiredPaused: (cb) => {
        ipcRenderer.on('camera-required-paused', (_e, data) => cb(data));
    },
    onCameraStop: (cb) => {
        ipcRenderer.on('camera-stop', (_e, data) => cb(data));
    },
    onStats: (cb) => {
        ipcRenderer.on('stats-update', (_e, data) => cb(data));
    },
    onSessionPaused: (cb) => {
        ipcRenderer.on('session-paused', () => cb());
    },
    onShow: (cb) => {
        ipcRenderer.on('app-show', () => cb());
    },
    onToday: (cb) => {
        ipcRenderer.on('today-update', (_e, today) => cb(today));
    },
    onUpdateAvailable: (cb) => {
        ipcRenderer.on('update-available', (_e, data) => cb(data));
    },
    onForcedSignOut: (cb) => {
        ipcRenderer.on('forced-sign-out', (_e, data) => cb(data));
    },
    onAutoClockOut: (cb) => {
        ipcRenderer.on('auto-clock-out', (_e, data) => cb(data));
    },
    onLoginStatus: (cb) => {
        ipcRenderer.on('login-status', (_e, data) => cb(data));
    },
});
