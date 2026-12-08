export function useFormatting() {
    const formatCurrency = (amount: number | string | null | undefined, minimumFractionDigits = 2): string => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
            minimumFractionDigits,
        }).format(Number(amount || 0));
    };

    const formatNaira = (amount: number | string | null | undefined, minimumFractionDigits = 2): string => {
        return '₦' + Number(amount || 0).toLocaleString('en-NG', { minimumFractionDigits });
    };

    const formatDate = (dateString: string | null | undefined): string => {
        if (!dateString) return 'N/A';
        return new Date(dateString).toLocaleDateString('en-NG', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
        });
    };

    return {
        formatCurrency,
        formatNaira,
        formatDate,
    };
}
