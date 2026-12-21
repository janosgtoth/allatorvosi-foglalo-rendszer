/** A rendelő Facebook-oldala (Page Plugin). Az `src`-t a szerver adja, csak facebook.com címmel. */
export function FacebookPage({ src }: { src: string }) {
    return (
        <section
            aria-labelledby="facebook"
            className="mx-auto max-w-xl px-5 pb-10"
        >
            <h2 id="facebook" className="mb-3 text-lg font-extrabold">
                Kövessen minket a Facebookon
            </h2>
            {/* A plugin 180–500 px széles; a tároló szélességéhez igazodik (adapt_container_width). */}
            <iframe
                src={src}
                title="A rendelő Facebook-oldala"
                loading="lazy"
                height={500}
                className="block w-full max-w-[500px] border-0"
            />
        </section>
    );
}
