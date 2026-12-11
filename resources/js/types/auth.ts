export type User = {
    id: number;
    name: string;
    email: string;
    role: 'owner' | 'admin' | 'user';
    profile_photo_url: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    isManager: boolean;
};
