<?php

return [
    ['GET', '/', fn(PDO $db) => json_response(['status' => 'OK', 'message' => 'Noternal PHP backend running'])],
    ['GET', '/api/health', fn(PDO $db) => json_response(['status' => 'OK', 'message' => 'Noternal PHP backend ready'])],

    ['POST', '/api/auth/register', fn(PDO $db) => (new AuthController($db))->register()],
    ['POST', '/api/auth/login', fn(PDO $db) => (new AuthController($db))->login()],
    ['POST', '/api/auth/logout', fn(PDO $db) => (new AuthController($db))->logout()],
    ['GET', '/api/auth/me', fn(PDO $db) => (new AuthController($db))->me()],
    ['GET', '/api/auth/activate', fn(PDO $db) => (new AuthController($db))->activate()],
    ['GET', '/api/auth/activation-status', fn(PDO $db) => (new AuthController($db))->activationStatus()],
    ['POST', '/api/auth/resend-activation', fn(PDO $db) => (new AuthController($db))->resendActivation()],
    ['POST', '/api/auth/change-password', fn(PDO $db) => (new AuthController($db))->changePassword()],
    ['POST', '/api/auth/forgot-password', fn(PDO $db) => (new AuthController($db))->forgotPassword()],
    ['POST', '/api/auth/verify-reset-otp', fn(PDO $db) => (new AuthController($db))->verifyResetOtp()],
    ['POST', '/api/auth/reset-password', fn(PDO $db) => (new AuthController($db))->resetPassword()],

    ['GET', '/api/users/lookup', fn(PDO $db) => (new UserController($db))->lookup()],
    ['PUT', '/api/user/profile', fn(PDO $db) => (new UserController($db))->updateProfile()],
    ['PUT', '/api/user/display-name', fn(PDO $db) => (new UserController($db))->updateProfile()],
    ['POST', '/api/user/avatar', fn(PDO $db) => (new UserController($db))->updateAvatar()],

    ['POST', '/api/ws-token', fn(PDO $db) => (new WsTokenController($db))->issue()],

    ['GET', '/api/notes/shared', fn(PDO $db) => (new ShareController($db))->sharedWithMe()],
    ['GET', '/api/notes/search', fn(PDO $db) => (new NoteController($db))->search()],
    ['GET', '/api/notes', fn(PDO $db) => (new NoteController($db))->list()],
    ['POST', '/api/notes', fn(PDO $db) => (new NoteController($db))->create()],
    ['GET', '/api/notes/:id', fn(PDO $db) => (new NoteController($db))->get()],
    ['PUT', '/api/notes/:id', fn(PDO $db) => (new NoteController($db))->update()],
    ['DELETE', '/api/notes/:id', fn(PDO $db) => (new NoteController($db))->delete()],
    ['PATCH', '/api/notes/:id/pin', fn(PDO $db) => (new NoteController($db))->pin()],

    ['POST', '/api/notes/:id/lock', fn(PDO $db) => (new NoteController($db))->lock()],
    ['PATCH', '/api/notes/:id/lock', fn(PDO $db) => (new NoteController($db))->changeLockPassword()],
    ['POST', '/api/notes/:id/unlock', fn(PDO $db) => (new NoteController($db))->unlock()],
    ['POST', '/api/notes/:id/verify-password', fn(PDO $db) => (new NoteController($db))->verifyPassword()],

    ['DELETE', '/api/notes/:id/images/:imageId', fn(PDO $db) => (new NoteController($db))->deleteImage()],
    ['POST', '/api/notes/:id/images', fn(PDO $db) => (new NoteController($db))->uploadImage()],

    ['DELETE', '/api/notes/:id/shares/me', fn(PDO $db) => (new ShareController($db))->leave()],
    ['DELETE', '/api/notes/:id/shares/:sid', fn(PDO $db) => (new ShareController($db))->revoke()],
    ['PATCH', '/api/notes/:id/shares/:sid', fn(PDO $db) => (new ShareController($db))->updatePermission()],
    ['GET', '/api/notes/:id/shares', fn(PDO $db) => (new ShareController($db))->list()],
    ['POST', '/api/notes/:id/shares', fn(PDO $db) => (new ShareController($db))->create()],

    ['DELETE', '/api/notes/:id/labels/:labelId', fn(PDO $db) => (new LabelController($db))->detachLabel()],
    ['POST', '/api/notes/:id/labels', fn(PDO $db) => (new LabelController($db))->attachLabel()],
    ['GET', '/api/labels', fn(PDO $db) => (new LabelController($db))->list()],
    ['POST', '/api/labels', fn(PDO $db) => (new LabelController($db))->create()],
    ['PUT', '/api/labels/:id', fn(PDO $db) => (new LabelController($db))->update()],
    ['DELETE', '/api/labels/:id', fn(PDO $db) => (new LabelController($db))->delete()],
];
