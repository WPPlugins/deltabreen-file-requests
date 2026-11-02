// Settings, Share: each Copy button copies the shortcode or address beside it, says so for a moment, and tells screen
// readers. Without the script, or where the browser refuses the clipboard, the text beside it can still be selected.

const status = document.getElementById('deltabreen-share-copied')

document.querySelectorAll<HTMLButtonElement>('button.deltabreen-share-copy').forEach((button) => {
  const words = button.textContent ?? ''
  button.hidden = false
  button.addEventListener('click', () => {
    void navigator.clipboard.writeText(button.dataset.copy ?? '').then(
      () => {
        const done = button.dataset.done ?? words
        button.textContent = done
        if (status) status.textContent = done
        window.setTimeout(() => {
          button.textContent = words
          if (status) status.textContent = ''
        }, 2000)
      },
      () => {
        // The clipboard was refused: select the text beside the button so it can be copied by hand.
        const code = button.previousElementSibling
        if (code) window.getSelection()?.selectAllChildren(code)
      },
    )
  })
})

export {}
