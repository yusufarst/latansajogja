export type Role = 'owner' | 'admin';

export type User = {
    id: number;
    name: string;
    email: string;
    two_factor_enabled: boolean;
    role: Role;
    role_label: string;
};

export type Auth = {
    user: User;
    /** Capability ids of the signed-in user (`users.manage`, …); the UI hides what the server would refuse (VR-01). */
    capabilities: string[];
};

/** A company inside the user's scope (shared prop `companies`). */
export type ScopedCompany = {
    id: number;
    code: string;
    legal_name: string;
    /**
     * A deactivated company stays in scope for its existing projects but starts no new one (BR-05). Absent where a page
     * replaces the shared list with its own list of active companies (the stock pages).
     */
    is_active?: boolean;
};

/** One-time flash that carries a generated temporary password (A-USR-01, A-USR-03); never persisted by the UI. */
export type TemporaryPasswordFlash = {
    name: string;
    password: string;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
